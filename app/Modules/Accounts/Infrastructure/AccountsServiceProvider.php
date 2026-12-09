<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\Invitations;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishListener;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\Sessions;
use App\Modules\Accounts\Contracts\StartPages;
use App\Modules\Accounts\Domain\PasswordPolicy;
use App\Platform\Audit\AuditTrail;
use App\Platform\Localisation\AccountLanguages;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Fortify;

/**
 * The Accounts module (ADR-0032): its store, the password policy with the bundled list of
 * compromised passwords, and Fortify's sign-in by username with the second factor.
 */
final class AccountsServiceProvider extends ServiceProvider
{
    public const string COMPROMISED = 'resources/security/compromised-passwords.txt';

    public function register(): void
    {
        $this->app->singleton(PasswordPolicy::class, fn (): PasswordPolicy => new PasswordPolicy(self::compromised(base_path(self::COMPROMISED))));
        $this->app->singleton(AccountStore::class);
        $this->app->alias(AccountStore::class, Accounts::class);
        $this->app->alias(AccountStore::class, AccountLanguages::class);
        $this->app->singleton(SignInAttempts::class);
        $this->app->singleton(SignIn::class);
        $this->app->singleton(SessionTable::class);
        $this->app->alias(SessionTable::class, Sessions::class);
        $this->app->singleton(PermissionStore::class);
        $this->app->alias(PermissionStore::class, Permissions::class);
        $this->app->singleton(ParishTable::class);
        $this->app->when(ParishTable::class)->needs('$listeners')->giveTagged(ParishListener::TAG);
        $this->app->alias(ParishTable::class, Parishes::class);
        $this->app->singleton(CalendarDayTable::class);
        $this->app->alias(CalendarDayTable::class, CalendarDays::class);
        $this->app->singleton(AccessTokenTable::class);
        $this->app->alias(AccessTokenTable::class, AccessTokens::class);
        $this->app->singleton(ExportProfileTable::class);
        $this->app->alias(ExportProfileTable::class, ExportProfiles::class);
        $this->app->singleton(InvitationStore::class);
        $this->app->alias(InvitationStore::class, Invitations::class);
        $this->app->bind(StartPages::class, StartPageSettings::class);
    }

    public function boot(): void
    {
        // Every permission is a gate ability; the grants are read again for each check (ADR-0034 item 3).
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (Account $account, ?int $parish = null): bool => $this->app->make(Permissions::class)->allows($account->id, $permission, $parish));
        }
        // A refused permission is an attempt the administrators may want to see (FR-ADM-035, ADR-0042 item 10).
        Gate::after(function (mixed $account, string $ability, mixed $result): void {
            if ($result === false && Permission::tryFrom($ability) !== null) {
                $this->app->make(AuditTrail::class)->record('access.refused', 'permission', $ability);
            }
        });
        Event::listen(Login::class, function (Login $login): void {
            if ($login->guard === 'web') {
                $this->app->make(SessionTable::class)->signedIn($this->app->make(Session::class));
                $this->audited('accounts.signed-in', $login->user);
            }
        });
        Event::listen(Logout::class, fn (Logout $logout) => $this->audited('accounts.signed-out', $logout->user));
        // The second factor's changes and failures (NFR-SEC-037); Fortify writes them, the trail notes them.
        foreach ([
            TwoFactorAuthenticationEnabled::class => 'accounts.two-factor-enabled',
            TwoFactorAuthenticationConfirmed::class => 'accounts.two-factor-confirmed',
            TwoFactorAuthenticationDisabled::class => 'accounts.two-factor-disabled',
            TwoFactorAuthenticationFailed::class => 'accounts.two-factor-failed',
            RecoveryCodesGenerated::class => 'accounts.recovery-codes-generated',
            RecoveryCodeReplaced::class => 'accounts.recovery-code-used',
        ] as $event => $action) {
            Event::listen($event, fn (object $fired) => $this->audited($action, property_exists($fired, 'user') ? $fired->user : null));
        }

        Fortify::authenticateUsing(fn (Request $request): ?Account => $this->app->make(SignIn::class)->attempt($request));
        // Fortify's own sign-in limit is left out: SignIn delays failures itself (item 8).
        Fortify::authenticateThrough(static fn (): array => [
            IgnoreRememberMe::class,
            RedirectIfTwoFactorAuthenticatable::class,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
        ]);

        Fortify::loginView(static fn (Request $request) => Inertia::render('auth/Login', [
            'status' => $request->session()->get('status'),
        ]));
        Fortify::twoFactorChallengeView(static fn () => Inertia::render('auth/TwoFactorChallenge'));
        Fortify::confirmPasswordView(static fn () => Inertia::render('auth/ConfirmPassword'));

        RateLimiter::for('two-factor', static fn (Request $request): Limit => Limit::perMinute(5)->by(self::pending($request)));
    }

    private function audited(string $action, mixed $account): void
    {
        $this->app->make(AuditTrail::class)->record($action, 'account', $account instanceof Account ? $account->id : null);
    }

    /** The account waiting for its second factor, which the two-factor limiter counts by. */
    private static function pending(Request $request): string
    {
        $id = $request->session()->get('login.id');

        return is_scalar($id) ? (string) $id : '';
    }

    /** @return list<string> the passwords of the list, without its comment lines */
    public static function compromised(string $path): array
    {
        $lines = is_file($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;

        return array_values(array_filter($lines === false ? [] : $lines, static fn (string $line): bool => ! str_starts_with($line, '#')));
    }
}
