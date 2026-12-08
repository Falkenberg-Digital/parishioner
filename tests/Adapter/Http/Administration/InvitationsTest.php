<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\AccountsController;
use App\Adapters\Http\Administration\AuditController;
use App\Adapters\Http\Administration\InvitationsController;
use App\Adapters\Http\Auth\InvitationController;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Invitations;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Accounts\Infrastructure\InvitationMail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** An administrator invites a person, who opens their account with the link; deactivated accounts are deleted (ADR-0037). */
#[CoversClass(InvitationsController::class)]
#[CoversClass(InvitationController::class)]
#[CoversClass(AccountsController::class)]
#[CoversClass(AuditController::class)]
final class InvitationsTest extends TestCase
{
    use TenantDatabases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z')));
        $this->freezeSecond();
        Mail::fake();
    }

    private function administrator(): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create(['username' => 'admin']);
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::AdministerTenant)]);

        return $account;
    }

    /** The token of the last invitation mail, mailed when the response of the invitation was sent. */
    private function token(): string
    {
        $link = '';
        Mail::assertSent(InvitationMail::class, static function (InvitationMail $mail) use (&$link): bool {
            $link = $mail->link;

            return true;
        });

        return substr($link, strrpos($link, '/') + 1);
    }

    #[Requirement('FR-USR-029')]
    public function test_the_form_gets_the_invitation_mail_in_every_language_to_preview_it(): void
    {
        $days = $this->app->make(Invitations::class)->lifetimeDays();

        $this->actingAs($this->administrator())->get(route('admin.invitations.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('preview.days', $days)
            ->where('preview.mails.de.greeting', 'Guten Tag :name')
            ->where('preview.mails.en.greeting', 'Hello :name')
            ->where('preview.mails.de.link', trans_choice('mail.invitation.link', $days, ['days' => $days], 'de'))
            ->has('preview.mails', count(Invitations::LANGUAGES))
            ->has('preview.host')
            ->has('preview.link'));
    }

    #[Requirement('FR-USR-029')]
    #[Requirement('FR-USR-030')]
    public function test_an_invited_person_opens_their_account_and_signs_in_without_permissions(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->get(route('admin.invitations.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Invite')
            ->where('languages', Invitations::LANGUAGES));

        $this->post(route('admin.invitations.store'), ['first_name' => ' Anna ', 'last_name' => 'Muster', 'email' => 'anna@example.ch', 'language' => 'fr'])
            ->assertRedirect(route('admin.accounts.index'));

        Mail::assertSent(InvitationMail::class, static fn (InvitationMail $mail): bool => $mail->hasTo('anna@example.ch') && $mail->name === 'Anna Muster' && $mail->locale === 'fr');
        $this->get(route('admin.accounts.index'))->assertInertia(fn (Assert $page) => $page
            ->has('invitations', 1)
            ->where('invitations.0.name', 'Anna Muster')
            ->where('invitations.0.state', 'open')
            ->where('invitations.0.language', 'fr')
            ->where('invitations.0.sentAt', strtotime('2026-12-07T08:00:00Z'))
            ->where('invitations.0.expiresAt', strtotime('2026-12-14T08:00:00Z')));
        self::assertSame($admin->id, (int) DB::table('account_invitations')->value('invited_by'));
        $token = $this->token();

        $this->app['auth']->forgetGuards();
        $this->get(route('invitation.show', ['token' => $token]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/AcceptInvitation')
            ->where('valid', true)
            ->where('token', $token));
        $this->post(route('invitation.accept', ['token' => $token]), ['username' => 'anna', 'password' => 'Glockenturm-Abendmesse-42', 'password_confirmation' => 'Glockenturm-Abendmesse-42'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', __('invitation.accepted'));

        $this->post(route('login.store'), ['username' => 'anna', 'password' => 'Glockenturm-Abendmesse-42'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.user.permissions', []));
        $this->get(route('invitation.show', ['token' => $token]))->assertRedirect(route('dashboard'));
    }

    #[Requirement('FR-USR-030')]
    public function test_a_link_that_names_no_open_invitation_gets_the_same_page_and_opens_no_account(): void
    {
        foreach (['no-such-token', str_repeat('a', 43)] as $token) {
            $this->get(route('invitation.show', ['token' => $token]))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('auth/AcceptInvitation')
                ->where('valid', false)
                ->where('token', null));
            $this->post(route('invitation.accept', ['token' => $token]), ['username' => 'anna', 'password' => 'Glockenturm-Abendmesse-42', 'password_confirmation' => 'Glockenturm-Abendmesse-42'])
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('valid', false));
        }
        self::assertSame(0, DB::table('accounts')->count());
    }

    #[Requirement('FR-USR-030')]
    public function test_a_refused_username_or_password_is_explained_and_the_invitation_stays_open(): void
    {
        $this->actingAs($this->administrator())->post(route('admin.invitations.store'), ['first_name' => 'Anna', 'last_name' => 'Muster', 'email' => 'anna@example.ch', 'language' => 'en']);
        $token = $this->token();
        $this->app['auth']->forgetGuards();

        $this->post(route('invitation.accept', ['token' => $token]), ['username' => 'admin', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['username' => __('username.taken'), 'password' => __('password.too_short')]);
        $this->post(route('invitation.accept', ['token' => $token]), ['username' => 'anna', 'password' => 'Glockenturm-Abendmesse-42', 'password_confirmation' => 'other'])
            ->assertSessionHasErrors('password');
        self::assertSame(1, DB::table('accounts')->count());
        $this->get(route('invitation.show', ['token' => $token]))->assertInertia(fn (Assert $page) => $page->where('valid', true));
    }

    #[Requirement('FR-USR-029')]
    public function test_an_administrator_withdraws_an_invitation_and_sends_it_again(): void
    {
        $this->actingAs($this->administrator())->post(route('admin.invitations.store'), ['first_name' => 'Anna', 'last_name' => 'Muster', 'email' => 'anna@example.ch', 'language' => 'en']);
        $first = (int) DB::table('account_invitations')->value('id');
        $token = $this->token();

        $this->delete(route('admin.invitations.withdraw', ['invitation' => $first]))->assertRedirect(route('admin.accounts.index'));
        $this->get(route('admin.accounts.index'))->assertInertia(fn (Assert $page) => $page->where('invitations.0.state', 'withdrawn'));
        $this->post(route('admin.invitations.send', ['invitation' => $first]))->assertRedirect(route('admin.accounts.index'));

        Mail::assertSentCount(2);
        self::assertNotSame($token, $this->token());
        $this->get(route('admin.accounts.index'))->assertInertia(fn (Assert $page) => $page->has('invitations', 1)->where('invitations.0.state', 'open'));
        $this->post(route('admin.invitations.send', ['invitation' => 999]))->assertSessionHasErrors(['invitation' => __('admin.invitations.cannot_send')]);
    }

    #[Requirement('FR-USR-029')]
    public function test_the_invitation_form_checks_its_input(): void
    {
        $this->actingAs($this->administrator())
            ->post(route('admin.invitations.store'), ['first_name' => '', 'last_name' => str_repeat('a', 101), 'email' => 'not an address', 'language' => 'es'])
            ->assertSessionHasErrors(['first_name', 'last_name', 'email', 'language']);

        self::assertSame(0, DB::table('account_invitations')->count());
        self::assertSame(1, DB::table('people')->count());
    }

    #[Requirement('NFR-SEC-012')]
    public function test_invitations_are_closed_to_accounts_that_do_not_administer_the_tenant(): void
    {
        $this->actingAs(AccountFactory::new()->create());

        $this->get(route('admin.invitations.create'))->assertForbidden();
        $this->post(route('admin.invitations.store'), ['first_name' => 'Anna', 'last_name' => 'Muster', 'email' => 'anna@example.ch', 'language' => 'en'])->assertForbidden();
        $this->delete(route('admin.invitations.withdraw', ['invitation' => 1]))->assertForbidden();
        $this->post(route('admin.invitations.send', ['invitation' => 1]))->assertForbidden();
        $this->delete(route('admin.accounts.destroy', ['account' => 1]))->assertForbidden();
    }

    #[Requirement('FR-ADM-005')]
    #[Requirement('FR-USR-032')]
    public function test_an_administrator_deletes_a_deactivated_account_and_the_trail_names_it_as_deleted(): void
    {
        $admin = $this->administrator();
        $active = AccountFactory::new()->create(['username' => 'anna']);
        $this->actingAs($admin)->delete(route('admin.accounts.destroy', ['account' => $active->id]))
            ->assertSessionHasErrors(['status' => __('admin.accounts.delete_deactivated_only')]);
        $this->delete(route('admin.accounts.destroy', ['account' => $admin->id]))->assertSessionHasErrors('status');
        $this->post(route('admin.accounts.deactivate', ['account' => $active->id]));

        $this->delete(route('admin.accounts.destroy', ['account' => $active->id]))->assertRedirect(route('admin.accounts.index'));

        self::assertSame(0, Account::query()->whereKey($active->id)->count());
        self::assertSame(1, DB::table('people')->where('id', $active->person_id)->count());
        $this->delete(route('admin.accounts.destroy', ['account' => $active->id]))->assertNotFound();
        $this->get(route('admin.audit.index', ['action' => 'accounts.deleted']))->assertInertia(fn (Assert $page) => $page
            ->where('records.0.subject', __('admin.audit.deleted_account', ['id' => (string) $active->id]))
            ->where('records.0.before', ['username' => 'anna', 'status' => AccountStatus::Deactivated->value]));
        $this->get(route('admin.audit.index', ['action' => 'accounts.deactivated']))->assertInertia(fn (Assert $page) => $page
            ->where('records.0.subject', __('admin.audit.deleted_account', ['id' => (string) $active->id])));
    }

    #[Requirement('NFR-SEC-037')]
    public function test_the_trail_names_the_invited_person(): void
    {
        $this->actingAs($this->administrator())->post(route('admin.invitations.store'), ['first_name' => 'Anna', 'last_name' => 'Muster', 'email' => 'anna@example.ch', 'language' => 'en']);

        $this->get(route('admin.audit.index', ['action' => 'accounts.invited']))->assertInertia(fn (Assert $page) => $page
            ->where('records.0.subject', 'Anna Muster')
            ->where('records.0.actor', 'admin'));
    }
}
