<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Adapters\Http\HttpServiceProvider;
use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\Communication\Infrastructure\CommunicationServiceProvider;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Modules\Metrics\Infrastructure\MetricsServiceProvider;
use App\Modules\People\Infrastructure\PeopleServiceProvider;
use App\Modules\Registration\Infrastructure\RegistrationServiceProvider;
use App\Modules\Scheduling\Infrastructure\SchedulingServiceProvider;
use App\Platform\Localisation\AccountLanguages;
use App\Platform\Localisation\LocaleNegotiator;
use App\Platform\Localisation\Messages;
use App\Platform\Localisation\Regional;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Localisation\SetLocale;
use App\Platform\PlatformServiceProvider;
use App\Platform\Time\Clock;
use App\Platform\Time\SystemClock;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Requirement;
use Tests\TestCase;

/** Boots the application without touching the database. */
#[CoversClass(Messages::class)]
#[CoversClass(SetLocale::class)]
#[CoversClass(PlatformServiceProvider::class)]
#[UsesClass(AccountsServiceProvider::class)]
#[UsesClass(LocaleNegotiator::class)]
#[UsesClass(RegionalPreferences::class)]
#[UsesClass(PeopleServiceProvider::class)]
#[UsesClass(RegistrationServiceProvider::class)]
#[UsesClass(ListsServiceProvider::class)]
#[UsesClass(CommunicationServiceProvider::class)]
#[UsesClass(SchedulingServiceProvider::class)]
#[Requirement('NFR-I18N-001')]
#[Requirement('NFR-I18N-002')]
#[Requirement('NFR-I18N-003')]
#[UsesClass(HttpServiceProvider::class)]
#[UsesClass(MetricsServiceProvider::class)]
final class LocalisationTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function catalogues(): iterable
    {
        yield 'English' => ['en', 'en'];
        yield 'German uses the Swiss German catalogue' => ['de', 'de_CH'];
        yield 'French' => ['fr', 'fr'];
        yield 'Italian' => ['it', 'it'];
        yield 'pseudo-locale' => ['en_XA', 'en_XA'];
    }

    #[DataProvider('catalogues')]
    public function test_each_locale_reads_its_catalogue(string $locale, string $catalogue): void
    {
        self::assertSame($catalogue, Messages::catalogueFor($locale));
    }

    public function test_the_messages_are_the_flat_catalogue(): void
    {
        $en = Messages::forLocale('en');
        $de = Messages::forLocale('de');

        self::assertSame('Log in', $en['signin.submit'] ?? null);
        self::assertSame([], array_diff_key($en, $de));
        self::assertStringNotContainsString('ß', implode(' ', $de));
    }

    public function test_an_unknown_locale_has_no_messages(): void
    {
        self::assertSame([], Messages::forLocale('xx'));
    }

    /** @return iterable<string, array{bool, ?string, string, string, list<string>, ?string}> */
    public static function requests(): iterable
    {
        yield 'German' => [false, 'de-CH,de;q=0.9', 'de', 'de', ['en', 'de'], null];
        yield 'no header' => [false, null, 'en', 'en', ['en', 'de'], null];
        yield 'a language the tenant has not enabled' => [false, 'fr-CH,fr;q=0.9,de;q=0.5', 'de', 'de', ['en', 'de'], null];
        yield 'pseudo outside production' => [false, 'en-XA', 'en_XA', 'en-XA', ['en'], null];
        yield 'no pseudo in production' => [true, 'en-XA', 'en', 'en', ['en'], null];
        yield 'the account language before the header' => [false, 'de', 'it', 'it', ['en', 'de', 'it'], 'it'];
        yield 'English when the account language is not enabled' => [false, 'de', 'en', 'en', ['en', 'de'], 'fr'];
    }

    /** @param list<string> $enabled */
    #[DataProvider('requests')]
    public function test_the_middleware_sets_the_locale_and_the_headers(bool $production, ?string $header, string $locale, string $contentLanguage, array $enabled, ?string $accountLanguage): void
    {
        $this->app->detectEnvironment(fn (): string => $production ? 'production' : 'testing');
        $request = Request::create('/');
        if ($header !== null) {
            $request->headers->set('Accept-Language', $header);
        }
        if ($accountLanguage !== null) {
            $request->setUserResolver(fn (): GenericUser => new GenericUser(['id' => 7]));
        }

        $response = self::middleware($enabled, [7 => $accountLanguage])->handle($request, fn (): Response => new Response('ok'));

        self::assertSame($locale, $this->app->getLocale());
        self::assertSame($contentLanguage, $response->headers->get('Content-Language'));
        self::assertSame(['Accept-Language'], $response->getVary());
    }

    /**
     * @param  list<string>  $enabled
     * @param  array<int, ?string>  $languages
     */
    private static function middleware(array $enabled, array $languages): SetLocale
    {
        $regional = new readonly class($enabled) implements Regional
        {
            /** @param list<string> $enabled */
            public function __construct(private array $enabled) {}

            public function current(): RegionalPreferences
            {
                return new RegionalPreferences($this->enabled, 'CH', 'Europe/Zurich', 'locale', 1);
            }
        };
        $accounts = new readonly class($languages) implements AccountLanguages
        {
            /** @param array<int, ?string> $languages */
            public function __construct(private array $languages) {}

            public function languageOf(int $account): ?string
            {
                return $this->languages[$account] ?? null;
            }
        };

        return new SetLocale($regional, $accounts);
    }

    public function test_the_platform_binds_the_system_clock_once(): void
    {
        $this->app->register(PlatformServiceProvider::class, force: true);

        self::assertInstanceOf(SystemClock::class, $this->app->make(Clock::class));
        self::assertSame($this->app->make(Clock::class), $this->app->make(Clock::class));
    }
}
