<?php

declare(strict_types=1);

namespace Tests\Adapter\Http;

use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

#[CoversNothing]
#[Requirement('NFR-I18N-002')]
final class LocaleTest extends TestCase
{
    use TenantDatabases;

    /** @return iterable<string, array{?string, string, string, string}> */
    public static function languages(): iterable
    {
        yield 'English by default' => [null, 'en', 'en', 'Log in'];
        yield 'German, Swiss spelling' => ['de-CH', 'de', 'de', 'Anmelden'];
        yield 'French' => ['fr', 'fr', 'fr', 'Se connecter'];
        yield 'Italian' => ['it-CH, de;q=0.5', 'it', 'it', 'Accedi'];
    }

    #[DataProvider('languages')]
    public function test_the_sign_in_page_speaks_the_negotiated_language(?string $header, string $locale, string $contentLanguage, string $submit): void
    {
        $response = $this->get(route('login'), $header === null ? [] : ['Accept-Language' => $header]);

        $response->assertOk()->assertHeader('Content-Language', $contentLanguage);
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/Login')
            ->where('i18n.locale', $locale)
            ->where('i18n.messages', fn ($messages): bool => $messages['signin.submit'] === $submit));
    }
}
