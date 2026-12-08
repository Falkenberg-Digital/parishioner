<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Directory;

use App\Adapters\Http\Directory\DirectoryController;
use App\Adapters\Http\Directory\GroupNames;
use App\Adapters\Http\Settings\ContactController;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\People\Contracts\ContactDetails;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\PersonDraft;
use App\Modules\People\Contracts\PersonGroups;
use App\Modules\People\Contracts\Visibility;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The directory pages, the person card and the own contact details (ADR-0092). */
#[CoversClass(DirectoryController::class)]
#[CoversClass(GroupNames::class)]
#[CoversClass(ContactController::class)]
final class DirectoryTest extends TestCase
{
    use TenantDatabases;

    private Account $maintainer;

    private Account $reader;

    private int $martin;

    private int $choir;

    private int $anna;

    protected function setUp(): void
    {
        parent::setUp();
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->maintainer = $this->account([new Grant(Permission::MaintainDirectory), new Grant(Permission::ViewContactData)]);
        $this->reader = $this->account([]);
        $choir = $this->app->make(PersonGroups::class)->add('Kirchenchor', null, $martin, $this->maintainer->id);
        self::assertIsInt($choir);
        $this->choir = $choir;
        $anna = $this->app->make(Directory::class)->create(new PersonDraft('Anna', 'Zürcher', 'AZ', 2, 'Sakristanin', 'Theologin', new ContactDetails('056 111 11 11', emails: ['anna@example.ch']), new Visibility(true, true, false), false, [$choir]), $this->maintainer->id);
        self::assertIsInt($anna);
        $this->anna = $anna;
    }

    /** @param list<Grant> $grants */
    private function account(array $grants): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account;
    }

    #[Requirement('FR-DIR-016')]
    #[Requirement('FR-DIR-017')]
    #[Requirement('FR-DIR-029')]
    #[Requirement('FR-DIR-030')]
    #[Requirement('NFR-PRIV-004')]
    public function test_every_view_has_one_column_set_and_contact_columns_only_for_who_may_read_them(): void
    {
        $this->actingAs($this->reader)->get(route('people.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('directory/Directory')
            ->where('view', 'alphabetical')
            ->where('columns', ['number', 'name', 'abbreviation', 'function', 'groups', 'visibility'])
            ->where('mayMaintain', false)
            ->where('people.rows', fn ($rows): bool => collect($rows)->firstWhere('id', $this->anna)['contact'] === null)
            ->where('people.rows', fn ($rows): bool => collect($rows)->firstWhere('id', $this->anna)['groups'] === ['Kirchenchor']));

        foreach (['grouped', 'archive'] as $view) {
            $this->actingAs($this->maintainer)->get(route('people.index', ['view' => $view]))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('view', $view)
                ->where('columns', ['number', 'name', 'abbreviation', 'function', 'groups', 'visibility', 'phones', 'emails'])
                ->where('mayMaintain', true));
        }
        $this->actingAs($this->maintainer)->get(route('people.index'))->assertInertia(fn (Assert $page) => $page
            ->where('people.rows', fn ($rows): bool => collect($rows)->firstWhere('id', $this->anna)['contact']['emails'] === ['anna@example.ch']));
    }

    #[Requirement('FR-DIR-013')]
    #[Requirement('FR-DIR-014')]
    #[Requirement('FR-DIR-010')]
    #[Requirement('FR-DIR-032')]
    public function test_the_grouped_view_opens_the_groups_its_address_names(): void
    {
        $this->actingAs($this->maintainer)->get(route('people.index', ['view' => 'grouped', 'open' => "{$this->choir},999999,x"]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('open', [$this->choir])
            ->where('people', null)
            ->where('groups', function ($groups): bool {
                $choir = collect($groups)->firstWhere('id', $this->choir);
                $closed = collect($groups)->firstWhere('id', '!=', $this->choir);

                return $choir['members'] === 1 && $choir['children'] === 0 && array_column($choir['people'], 'id') === [$this->anna]
                    && $choir['addresses'] === ['anna@example.ch'] && $closed['people'] === null;
            }));
        // Without the contact-data permission, no address of the group.
        $this->actingAs($this->reader)->get(route('people.index', ['view' => 'grouped', 'open' => (string) $this->choir]))->assertInertia(fn (Assert $page) => $page
            ->where('groups', fn ($groups): bool => collect($groups)->firstWhere('id', $this->choir)['addresses'] === []));
    }

    #[Requirement('FR-DIR-019')]
    #[Requirement('FR-DIR-034')]
    #[Requirement('FR-DIR-018')]
    #[Requirement('FR-DIR-022')]
    public function test_a_typed_name_is_kept_on_the_server_and_never_in_the_address(): void
    {
        $response = $this->actingAs($this->reader)->post(route('people.narrow'), ['name' => ' Zürch ', 'function' => '', 'keep' => ['view' => 'alphabetical', 'sort' => 'function', 'desc' => '1', 'size' => '25', 'page' => '3', 'n' => 'old']]);
        $address = (string) $response->headers->get('Location');

        self::assertStringNotContainsStringIgnoringCase('rch', $address);
        self::assertStringNotContainsString('page=', $address);
        self::assertMatchesRegularExpression('#/people\?(.*&)?n=[0-9a-f]{12}#', $address);
        $this->get($address)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('narrowing.name', 'Zürch')
            ->where('sort', 'function')
            ->where('descending', true)
            ->where('size', 25)
            ->where('people.total', 1)
            ->where('people.rows.0.id', $this->anna));
        // An empty narrowing clears it; an unknown key narrows nothing.
        self::assertStringNotContainsString('n=', (string) $this->post(route('people.narrow'), ['name' => '  ', 'function' => ''])->headers->get('Location'));
        $this->get(route('people.index', ['n' => 'unknown', 'size' => '7', 'sort' => 'shoe', 'group' => '999']))->assertInertia(fn (Assert $page) => $page
            ->where('narrowing', null)->where('size', 50)->where('sort', 'last_name')->where('group', null));
        $this->get(route('people.index', ['group' => (string) $this->choir]))->assertInertia(fn (Assert $page) => $page
            ->where('group', $this->choir)->where('people.total', 1));
    }

    #[Requirement('FR-DIR-020')]
    #[Requirement('FR-DIR-021')]
    #[Requirement('FR-DIR-033')]
    #[Requirement('FR-DIR-036')]
    public function test_the_card_shows_what_the_reader_may_see_and_leads_back(): void
    {
        $this->actingAs($this->reader)->get(route('people.show', ['person' => $this->anna, 'from' => '/bookings/7?from=%2Flists%2F3']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('directory/Person')
            ->where('person.name', 'Anna Zürcher')
            ->where('person.abbreviation', 'AZ')
            ->where('person.colourTag', 2)
            ->where('person.profession', 'Theologin')
            ->where('person.visibility', ['listInternally' => true, 'listPublicly' => true, 'showOnWebsite' => false])
            ->where('person.archived', false)
            ->where('person.contact', null)
            ->where('person.history', null)
            ->where('back', '/bookings/7?from=%2Flists%2F3'));
        foreach (['https://evil.example/', '//evil.example', '/admin/accounts', '/people\\x'] as $elsewhere) {
            $this->get(route('people.show', ['person' => $this->anna, 'from' => $elsewhere]))->assertInertia(fn (Assert $page) => $page->where('back', null));
        }
        $this->actingAs($this->maintainer)->get(route('people.show', $this->anna))->assertInertia(fn (Assert $page) => $page
            ->where('person.contact.businessPhone', '056 111 11 11')
            ->where('person.history.createdBy', fn ($name): bool => is_string($name) && $name !== '')
            ->where('mayMaintain', true));
        $this->get(route('people.show', 999_999))->assertNotFound();
    }

    #[Requirement('FR-DIR-023')]
    #[Requirement('FR-DIR-026')]
    public function test_a_maintainer_adds_a_person_and_is_told_about_a_likely_duplicate(): void
    {
        $this->actingAs($this->maintainer)->get(route('people.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('directory/PersonForm')
            ->where('person', null)
            ->where('limits', ['name' => 100, 'abbreviation' => 10, 'text' => 100, 'phone' => 40, 'emails' => 10])
            ->where('groups', fn ($groups): bool => collect($groups)->firstWhere('id', $this->choir)['path'] === 'St. Martin'));

        $response = $this->post(route('people.store'), [
            'given' => 'Andrea', 'family' => 'Zuercher', 'emails' => ['ANNA@example.ch', ''], 'listInternally' => '1', 'groups' => [(string) $this->choir], 'businessPhone' => '', 'colourTag' => '',
        ])->assertSessionHasNoErrors();
        $created = collect($this->app->make(Directory::class)->duplicates(new PersonDraft('Andrea', 'Zuercher')))->first();
        self::assertNotNull($created);
        $response->assertRedirect(route('people.show', $created->id));
        $number = $this->app->make(Directory::class)->details($this->anna, $this->maintainer->id)?->number;
        $response->assertInertiaFlash('toast.type', 'warning')->assertInertiaFlash('toast.message', __('directory.duplicates', ['names' => "Anna Zürcher ({$number})"]));
        $card = $this->app->make(Directory::class)->details($created->id, $this->maintainer->id);
        self::assertSame([['ANNA@example.ch'], [$this->choir], true, null], [$card?->contact?->emails, $card?->groups, $card?->visibility->listInternally, $card?->colourTag]);
    }

    #[Requirement('FR-DIR-024')]
    #[Requirement('FR-DIR-005')]
    #[Requirement('FR-DIR-028')]
    public function test_a_maintainer_changes_archives_and_restores_a_person(): void
    {
        $this->actingAs($this->maintainer)->get(route('people.edit', $this->anna))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('person.given', 'Anna')
            ->where('person.groups', [$this->choir])
            ->where('person.contact.emails', ['anna@example.ch']));
        $this->put(route('people.update', $this->anna), ['given' => 'Anna', 'family' => 'Zürcher', 'abbreviation' => 'AZ', 'function' => 'Leitende Sakristanin', 'listInternally' => '1'])
            ->assertRedirect(route('people.show', $this->anna))
            ->assertInertiaFlash('toast.message', __('directory.saved'));
        $this->put(route('people.update', $this->anna), ['given' => '', 'family' => 'Zürcher', 'abbreviation' => str_repeat('x', 11), 'emails' => ['no']])
            ->assertSessionHasErrors(['given' => __('directory.problem.invalid_name'), 'abbreviation' => __('directory.problem.invalid_abbreviation'), 'emails' => __('directory.problem.invalid_email')]);
        $this->put(route('people.archive', $this->anna), ['archived' => '1'])->assertRedirect(route('people.show', $this->anna));
        self::assertTrue($this->app->make(Directory::class)->details($this->anna, $this->maintainer->id)?->archived);
        $this->put(route('people.archive', $this->anna), ['archived' => 'maybe'])->assertSessionHasErrors('archived');
        $this->put(route('people.archive', $this->anna), ['archived' => '0'])->assertInertiaFlash('toast.message', __('directory.restored'));
        $this->put(route('people.update', 999_999), ['given' => 'A', 'family' => 'B'])->assertNotFound();
        $this->put(route('people.archive', 999_999), ['archived' => '1'])->assertNotFound();
        $this->get(route('people.edit', 999_999))->assertNotFound();
        $details = $this->app->make(Directory::class)->details($this->anna, $this->maintainer->id);
        self::assertSame(['Leitende Sakristanin', [], false], [$details?->function, $details?->groups, $details?->archived]);
    }

    #[Requirement('FR-DIR-035')]
    public function test_only_the_directory_permission_changes_a_person_or_their_flags(): void
    {
        $this->actingAs($this->reader);
        $this->get(route('people.create'))->assertForbidden();
        $this->post(route('people.store'), ['given' => 'A', 'family' => 'B'])->assertForbidden();
        $this->get(route('people.edit', $this->anna))->assertForbidden();
        $this->put(route('people.update', $this->anna), ['given' => 'Anna', 'family' => 'Zürcher', 'listPublicly' => '1'])->assertForbidden();
        $this->put(route('people.archive', $this->anna), ['archived' => '1'])->assertForbidden();
        self::assertFalse($this->app->make(Directory::class)->details($this->anna, $this->reader->id)?->visibility->showOnWebsite);
    }

    #[Requirement('FR-DIR-025')]
    public function test_a_person_keeps_their_own_contact_details_and_nothing_else(): void
    {
        $own = (int) $this->app->make(Accounts::class)->find($this->reader->id)?->personId;
        $this->actingAs($this->reader)->get(route('contact.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/Contact')
            ->where('limits', ['phone' => 40, 'emails' => 10])
            ->where('contact.emails', fn ($emails): bool => count($emails) === 1));
        $this->put(route('contact.update'), ['privateMobile' => '079 123 45 67', 'emails' => ['me@example.ch'], 'given' => 'Hacker', 'listPublicly' => '1'])
            ->assertRedirect(route('contact.edit'))
            ->assertInertiaFlash('toast.message', __('settings.contact.saved'));
        $this->put(route('contact.update'), ['privateMobile' => 'call me'])->assertSessionHasErrors(['privateMobile' => __('directory.problem.invalid_phone')]);

        $details = $this->app->make(Directory::class)->details($own, $this->reader->id);
        self::assertSame(['079 123 45 67', ['me@example.ch'], false], [$details?->contact?->privateMobile, $details?->contact?->emails, $details?->visibility->listPublicly]);
        self::assertNotSame('Hacker', $details?->name->given);
    }
}
