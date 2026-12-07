<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\AccountsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\ContactData;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\PersonProfile;
use App\Modules\People\Infrastructure\PeopleDirectory;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The accounts list sorts and finds names in the active locale (ADR-0043); contact fields follow ADR-0044. */
#[CoversClass(AccountsController::class)]
#[CoversClass(PeopleDirectory::class)]
#[CoversClass(PersonProfile::class)]
#[CoversClass(PersonName::class)]
#[CoversClass(ContactData::class)]
final class AccountNamesAndContactTest extends TestCase
{
    use TenantDatabases;

    /** @param list<Permission> $permissions */
    private function account(string $given, string $family, array $permissions = [], ?string $email = null): Account
    {
        $person = PersonFactory::new()->create(['first_name' => $given, 'last_name' => $family, 'email' => $email]);
        // A fixed username: a random one can hold a name these tests search for.
        $account = AccountFactory::new()->withTwoFactor()->create(['person_id' => $person->id, 'username' => 'user'.$person->id]);
        $this->app->make(Permissions::class)->replace($account->id, array_map(static fn (Permission $permission): Grant => new Grant($permission), $permissions));

        return $account;
    }

    #[Requirement('NFR-I18N-005')]
    public function test_the_accounts_are_listed_by_family_name_in_the_collation_of_the_interface_language(): void
    {
        $admin = $this->account('Zora', 'Zürcher', [Permission::AdministerTenant]);
        $this->account('Hans', 'Müller');
        $this->account('Luc', 'Bérard');
        $this->account('Ines', 'Berger');
        $this->account('Eva', 'de Weck');
        $this->account('Anna', 'Muller');

        $this->actingAs($admin)->get(route('admin.accounts.index'))->assertInertia(fn (Assert $page) => $page
            ->where('query', '')
            ->where('accounts', fn ($accounts): bool => array_column($accounts->all(), 'name') === ['Luc Bérard', 'Ines Berger', 'Eva de Weck', 'Anna Muller', 'Hans Müller', 'Zora Zürcher']));
    }

    #[Requirement('NFR-I18N-005')]
    public function test_a_search_finds_a_name_regardless_of_case_accents_and_umlaut_spelling(): void
    {
        $admin = $this->account('Zora', 'Zürcher', [Permission::AdministerTenant]);
        $this->account('Hans', 'Müller');
        $this->account('Luc', 'Bérard');
        $this->account('Anna', 'Muller');

        $names = fn (string $query): array => array_column(
            (array) ($this->actingAs($admin)->get(route('admin.accounts.index', ['q' => $query]))->viewData('page')['props']['accounts'] ?? []),
            'name',
        );

        self::assertSame(['Anna Muller', 'Hans Müller'], $names('MULLER'));
        self::assertSame(['Hans Müller'], $names('mueller'));
        self::assertSame(['Luc Bérard'], $names('berard'));
        self::assertSame([], $names('meier'));
        $this->get(route('admin.accounts.index', ['q' => ' Bérard ']))->assertInertia(fn (Assert $page) => $page->where('query', 'Bérard'));
    }

    #[Requirement('NFR-SEC-016')]
    public function test_the_e_mail_address_is_absent_for_an_administrator_without_the_contact_data_permission(): void
    {
        $admin = $this->account('Zora', 'Zürcher', [Permission::AdministerTenant]);
        $holder = $this->account('Hans', 'Müller', [], 'hans.mueller@example.ch');

        $response = $this->actingAs($admin)->get(route('admin.accounts.show', $holder->id));

        $response->assertInertia(fn (Assert $page) => $page->missing('account.email')->where('account.name', 'Hans Müller'));
        self::assertStringNotContainsString('hans.mueller@example.ch', (string) $response->getContent());
        self::assertStringNotContainsString('hans.mueller@example.ch', (string) $this->get(route('admin.accounts.index'))->getContent());
    }

    #[Requirement('NFR-SEC-016')]
    public function test_the_e_mail_address_is_shown_with_the_contact_data_permission_and_on_ones_own_account(): void
    {
        $admin = $this->account('Zora', 'Zürcher', [Permission::AdministerTenant, Permission::ViewContactData], 'zora@example.ch');
        $holder = $this->account('Hans', 'Müller', [], 'hans.mueller@example.ch');
        $without = $this->account('Eva', 'Ohne');
        $self = $this->account('Ida', 'Selbst', [Permission::AdministerTenant], 'ida@example.ch');

        $this->actingAs($admin)->get(route('admin.accounts.show', $holder->id))->assertInertia(fn (Assert $page) => $page->where('account.email', 'hans.mueller@example.ch'));
        $this->get(route('admin.accounts.show', $without->id))->assertInertia(fn (Assert $page) => $page->where('account.email', null));
        $this->actingAs($self)->get(route('admin.accounts.show', $self->id))->assertInertia(fn (Assert $page) => $page->where('account.email', 'ida@example.ch'));
        $this->get(route('admin.accounts.show', $admin->id))->assertInertia(fn (Assert $page) => $page->missing('account.email'));
    }

    #[Requirement('NFR-SEC-016')]
    public function test_the_profile_of_a_person_carries_contact_fields_only_for_who_may_see_them(): void
    {
        $viewer = $this->account('Zora', 'Zürcher');
        $holder = $this->account('Hans', 'Müller', [], 'hans.mueller@example.ch');
        $people = $this->app->make(PeopleDirectory::class);

        self::assertSame(['id' => $holder->person_id, 'name' => 'Hans Müller'], $people->profile($holder->person_id, $viewer->id)?->toArray());
        $this->app->make(Permissions::class)->replace($viewer->id, [new Grant(Permission::ViewContactData, [])]);
        self::assertSame(['id' => $holder->person_id, 'name' => 'Hans Müller', 'email' => 'hans.mueller@example.ch'], $people->profile($holder->person_id, $viewer->id)?->toArray());
        self::assertNull($people->profile(999_999, $viewer->id));
        self::assertSame([], $people->names([999_999]));
    }
}
