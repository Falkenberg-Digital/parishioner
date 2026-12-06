<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\People\Infrastructure\PeopleServiceProvider;
use App\Platform\Localisation\LocaleNegotiator;
use App\Platform\Localisation\Messages;
use App\Platform\Localisation\SetLocale;
use App\Platform\PlatformServiceProvider;
use App\Platform\Time\Clock;
use App\Platform\Time\SystemClock;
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
#[UsesClass(PeopleServiceProvider::class)]
#[Requirement('NFR-I18N-001')]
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

    /** @return iterable<string, array{bool, ?string, string, string}> */
    public static function requests(): iterable
    {
        yield 'German' => [false, 'de-CH,de;q=0.9', 'de', 'de'];
        yield 'no header' => [false, null, 'en', 'en'];
        yield 'pseudo outside production' => [false, 'en-XA', 'en_XA', 'en-XA'];
        yield 'no pseudo in production' => [true, 'en-XA', 'en', 'en'];
    }

    #[DataProvider('requests')]
    public function test_the_middleware_sets_the_locale_and_the_headers(bool $production, ?string $header, string $locale, string $contentLanguage): void
    {
        $this->app->detectEnvironment(fn (): string => $production ? 'production' : 'testing');
        $request = Request::create('/');
        if ($header !== null) {
            $request->headers->set('Accept-Language', $header);
        }

        $response = (new SetLocale)->handle($request, fn (): Response => new Response('ok'));

        self::assertSame($locale, $this->app->getLocale());
        self::assertSame($contentLanguage, $response->headers->get('Content-Language'));
        self::assertSame(['Accept-Language'], $response->getVary());
    }

    public function test_the_platform_binds_the_system_clock_once(): void
    {
        $this->app->register(PlatformServiceProvider::class, force: true);

        self::assertInstanceOf(SystemClock::class, $this->app->make(Clock::class));
        self::assertSame($this->app->make(Clock::class), $this->app->make(Clock::class));
    }
}
