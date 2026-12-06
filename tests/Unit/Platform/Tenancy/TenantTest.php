<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Tenancy;

use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantStatus;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(Tenant::class)]
#[Requirement('NFR-TEN-013')]
final class TenantTest extends TestCase
{
    private function tenant(int $id = 7, string $key = 'pfarrei-baden', string $database = 'st8nl_baden', string $username = 'st8nl_baden'): Tenant
    {
        return new Tenant($id, $key, TenantStatus::Active, $database, $username, 'not-shown');
    }

    /** @return iterable<string, array{string}> */
    public static function goodKeys(): iterable
    {
        yield 'two characters' => ['ab'];
        yield 'forty characters' => ['a'.str_repeat('b', 38).'c'];
        yield 'digits and hyphens' => ['region-3-west'];
        yield 'ends with a digit' => ['baden2'];
    }

    #[DataProvider('goodKeys')]
    public function test_a_key_of_lower_case_letters_digits_and_inner_hyphens_is_accepted(string $key): void
    {
        self::assertSame($key, $this->tenant(key: $key)->key);
    }

    /** @return iterable<string, array{string}> */
    public static function badKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'one character' => ['a'];
        yield 'forty-one characters' => ['a'.str_repeat('b', 39).'c'];
        yield 'upper case' => ['Baden'];
        yield 'leading hyphen' => ['-baden'];
        yield 'trailing hyphen' => ['baden-'];
        yield 'leading digit' => ['3baden'];
        yield 'dot' => ['baden.ch'];
        yield 'slash' => ['baden/../b'];
        yield 'space' => ['bad en'];
    }

    #[DataProvider('badKeys')]
    public function test_a_key_that_cannot_name_a_folder_or_cache_entry_safely_is_refused(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is not a tenant key');

        Tenant::assertKey($key);
    }

    public function test_a_tenant_with_a_bad_key_cannot_be_made(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('../b is not a tenant key: use 2 to 40 lower case letters, digits and inner hyphens.'));

        $this->tenant(key: '../b');
    }

    public function test_the_identifier_is_positive(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('A tenant identifier is a positive number.'));

        $this->tenant(id: 0);
    }

    public function test_the_first_identifier_is_accepted(): void
    {
        self::assertSame(1, $this->tenant(id: 1)->id);
    }

    public function test_a_tenant_needs_a_database(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('Tenant pfarrei-baden needs a database and a database user.'));

        $this->tenant(database: '');
    }

    public function test_a_tenant_needs_a_database_user(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('Tenant pfarrei-baden needs a database and a database user.'));

        $this->tenant(username: '');
    }

    public function test_the_password_is_kept_out_of_a_dump(): void
    {
        $tenant = $this->tenant();

        self::assertSame('not-shown', $tenant->password());
        self::assertSame(
            ['id' => 7, 'key' => 'pfarrei-baden', 'status' => 'active', 'database' => 'st8nl_baden', 'username' => 'st8nl_baden'],
            $tenant->__debugInfo(),
        );
        self::assertStringNotContainsString('not-shown', print_r($tenant, true));
    }

    public function test_a_status_change_keeps_everything_else(): void
    {
        $suspended = $this->tenant()->withStatus(TenantStatus::Suspended);

        self::assertSame(TenantStatus::Suspended, $suspended->status);
        self::assertSame([7, 'pfarrei-baden', 'st8nl_baden', 'st8nl_baden', 'not-shown'], [$suspended->id, $suspended->key, $suspended->database, $suspended->username, $suspended->password()]);
    }
}
