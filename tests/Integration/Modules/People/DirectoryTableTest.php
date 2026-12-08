<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\People;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\ContactDetails;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\DirectoryPage;
use App\Modules\People\Contracts\DirectoryQuery;
use App\Modules\People\Contracts\DirectorySort;
use App\Modules\People\Contracts\DirectoryView;
use App\Modules\People\Contracts\DuplicateCandidate;
use App\Modules\People\Contracts\PersonDetails;
use App\Modules\People\Contracts\PersonDraft;
use App\Modules\People\Contracts\PersonGroups;
use App\Modules\People\Contracts\PersonHistory;
use App\Modules\People\Contracts\PersonProblem;
use App\Modules\People\Contracts\PersonRefusal;
use App\Modules\People\Contracts\PublicChannel;
use App\Modules\People\Contracts\PublicPerson;
use App\Modules\People\Contracts\Visibility;
use App\Modules\People\Domain\DuplicateRules;
use App\Modules\People\Domain\PersonRules;
use App\Modules\People\Infrastructure\DirectoryTable;
use App\Modules\People\Infrastructure\PersonChecks;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The directory on the tenant's tables (ADR-0092). */
#[CoversClass(DirectoryTable::class)]
#[CoversClass(PersonDetails::class)]
#[CoversClass(DirectoryPage::class)]
#[CoversClass(ContactDetails::class)]
#[CoversClass(Visibility::class)]
#[CoversClass(PublicPerson::class)]
#[UsesClass(PersonRules::class)]
#[UsesClass(PersonChecks::class)]
#[UsesClass(DuplicateRules::class)]
#[UsesClass(PersonDraft::class)]
#[UsesClass(PersonRefusal::class)]
#[UsesClass(PersonProblem::class)]
#[UsesClass(DirectoryQuery::class)]
#[UsesClass(DuplicateCandidate::class)]
#[UsesClass(PersonHistory::class)]
final class DirectoryTableTest extends TestCase
{
    use TenantDatabases;

    private Directory $directory;

    private PersonGroups $groups;

    private int $admin;

    private int $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = $this->app->make(Directory::class);
        $this->groups = $this->app->make(PersonGroups::class);
        // Fixed names: a random name of the factory could match the narrowing of a test.
        $this->admin = AccountFactory::new()->create(['person_id' => PersonFactory::new()->create(['first_name' => 'Xaver', 'last_name' => 'Verwalter'])->id])->id;
        $this->reader = AccountFactory::new()->create(['person_id' => PersonFactory::new()->create(['first_name' => 'Yvo', 'last_name' => 'Leser'])->id])->id;
        $this->grant($this->admin, new Grant(Permission::MaintainDirectory), new Grant(Permission::ViewContactData));
    }

    private function grant(int $account, Grant ...$grants): void
    {
        $this->app->make(Permissions::class)->replace($account, array_values($grants));
    }

    private function add(PersonDraft $draft): int
    {
        $id = $this->directory->create($draft, $this->admin);
        self::assertIsInt($id);

        return $id;
    }

    private function details(int $person, int $viewer): PersonDetails
    {
        $details = $this->directory->details($person, $viewer);
        self::assertNotNull($details);

        return $details;
    }

    /** @return list<string> */
    private function names(DirectoryQuery $query, ?int $viewer = null): array
    {
        return array_map(static fn (PersonDetails $person): string => $person->name->display(), $this->directory->page($query, $viewer ?? $this->admin)->people);
    }

    /** @return list<AuditRecord> */
    private function audited(string $prefix): array
    {
        $records = array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records, static fn (AuditRecord $record): bool => str_starts_with($record->action, $prefix));

        return array_values(array_reverse($records));
    }

    #[Requirement('FR-DIR-001')]
    #[Requirement('FR-DIR-002')]
    #[Requirement('FR-DIR-003')]
    #[Requirement('FR-DIR-004')]
    #[Requirement('FR-DIR-006')]
    #[Requirement('FR-DIR-023')]
    #[Requirement('FR-DIR-036')]
    public function test_a_person_is_created_with_the_next_number_and_every_attribute(): void
    {
        $highest = max(array_map(fn (int $account): int => $this->details((int) $this->app->make(Accounts::class)->find($account)?->personId, $this->admin)->number, [$this->admin, $this->reader]));
        $group = $this->groups->add('Lektoren', null, null, $this->admin);
        self::assertIsInt($group);

        $anna = $this->add(new PersonDraft(' Anna ', 'Zürcher', 'AZ', 3, 'Sakristanin', 'Theologin', new ContactDetails('056 111 11 11', '056 222 22 22', '079 333 33 33', '079 444 44 44', ['anna@example.ch', 'az@example.ch']), new Visibility(true, true, false), false, [$group]));
        $bruno = $this->add(new PersonDraft('Bruno', 'Beispiel'));

        $card = $this->details($anna, $this->admin);
        self::assertSame([$highest + 1, $highest + 2], [$card->number, $this->details($bruno, $this->admin)->number]);
        self::assertSame(['Anna', 'Zürcher', 'AZ', 3, 'Sakristanin', 'Theologin'], [$card->name->given, $card->name->family, $card->abbreviation, $card->colourTag, $card->function, $card->profession]);
        self::assertSame(['businessPhone' => '056 111 11 11', 'privatePhone' => '056 222 22 22', 'businessMobile' => '079 333 33 33', 'privateMobile' => '079 444 44 44', 'emails' => ['anna@example.ch', 'az@example.ch']], $card->contact?->toArray());
        self::assertSame(['listInternally' => true, 'listPublicly' => true, 'showOnWebsite' => false], $card->visibility->toArray());
        self::assertSame([$group], $card->groups);
        self::assertFalse($card->archived);
        self::assertSame([$this->admin, $this->admin], [$card->history?->createdBy, $card->history?->changedBy]);
        self::assertSame('AZ', $card->short());
        self::assertSame('Bruno Beispiel', $this->details($bruno, $this->admin)->short());
        self::assertNull($this->directory->details(999_999, $this->admin));
    }

    #[Requirement('FR-DIR-006')]
    public function test_a_number_is_never_given_twice_even_after_the_highest_was_archived(): void
    {
        $first = $this->add(new PersonDraft('Anna', 'Zürcher'));
        $this->directory->setArchived($first, true, $this->admin);
        $second = $this->add(new PersonDraft('Bruno', 'Beispiel'));

        self::assertSame($this->details($first, $this->admin)->number + 1, $this->details($second, $this->admin)->number);
    }

    #[Requirement('FR-DIR-007')]
    #[Requirement('FR-DIR-015')]
    public function test_an_abbreviation_is_unique_and_only_groups_that_exist_are_assigned(): void
    {
        $anna = $this->add(new PersonDraft('Anna', 'Zürcher', 'AZ'));

        $taken = $this->directory->create(new PersonDraft('Andrea', 'Zeller', 'AZ', groups: [999_999]), $this->admin);
        self::assertInstanceOf(PersonRefusal::class, $taken);
        self::assertSame(['abbreviation' => PersonProblem::AbbreviationTaken, 'groups' => PersonProblem::UnknownGroup], $taken->problems);
        // A person keeps their own abbreviation when changed.
        self::assertNull($this->directory->change($anna, new PersonDraft('Anna', 'Zürcher', 'AZ', function: 'Sakristanin'), $this->admin));
        $invalid = $this->directory->create(new PersonDraft('', 'Zeller'), $this->admin);
        self::assertInstanceOf(PersonRefusal::class, $invalid);
    }

    #[Requirement('FR-DIR-024')]
    #[Requirement('FR-DIR-034')]
    #[Requirement('FR-DIR-036')]
    public function test_a_change_names_the_fields_it_touched_and_never_a_contact_detail(): void
    {
        $anna = $this->add(new PersonDraft('Anna', 'Zürcher', contact: new ContactDetails('056 111 11 11', emails: ['anna@example.ch'])));
        $editor = AccountFactory::new()->create()->id;
        $this->grant($editor, new Grant(Permission::MaintainDirectory));

        self::assertNull($this->directory->change($anna, new PersonDraft('Anna', 'Zürcher', function: 'Katechetin', contact: new ContactDetails('056 999 99 99', emails: ['neu@example.ch'])), $editor));
        self::assertNull($this->directory->change($anna, new PersonDraft('Anna', 'Zürcher', function: 'Katechetin', contact: new ContactDetails('056 999 99 99', emails: ['neu@example.ch'])), $this->admin));

        $records = $this->audited('people.');
        self::assertSame(['people.added', 'people.changed'], array_map(static fn (AuditRecord $record): string => $record->action, $records));
        self::assertSame(['fields' => ['function', 'businessPhone', 'emails']], $records[1]->after);
        $logged = (string) json_encode(array_map(static fn (AuditRecord $record): array => [$record->before, $record->after], $records));
        foreach (['056', 'anna@', 'neu@'] as $contact) {
            self::assertStringNotContainsString($contact, $logged);
        }
        self::assertSame($editor, $this->details($anna, $this->admin)->history?->changedBy);
        self::assertSame($this->admin, $this->details($anna, $this->admin)->history?->createdBy);
        $this->expectException(InvalidArgumentException::class);
        $this->directory->change(999_999, new PersonDraft('A', 'B'), $this->admin);
    }

    #[Requirement('FR-DIR-029')]
    #[Requirement('FR-DIR-030')]
    #[Requirement('NFR-PRIV-004')]
    #[Requirement('FR-DIR-036')]
    public function test_contact_details_and_history_reach_only_who_may_read_them(): void
    {
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $baden = $parishes->add('Baden', 'BAD');
        self::assertIsInt($martin);
        self::assertIsInt($baden);
        $martinGroup = $this->groups->add('Lektoren', null, $martin, $this->admin);
        self::assertIsInt($martinGroup);
        $anna = $this->add(new PersonDraft('Anna', 'Zürcher', contact: new ContactDetails('056 111 11 11'), groups: [$martinGroup]));
        $bruno = $this->add(new PersonDraft('Bruno', 'Beispiel', contact: new ContactDetails('056 222 22 22')));
        $scoped = AccountFactory::new()->create()->id;
        $this->grant($scoped, new Grant(Permission::ViewContactData, [$martin]));
        $elsewhere = AccountFactory::new()->create()->id;
        $this->grant($elsewhere, new Grant(Permission::ViewContactData, [$baden]));

        // Without the permission: names and labels only, and no history.
        $plain = $this->details($anna, $this->reader);
        self::assertNull($plain->contact);
        self::assertNull($plain->history);
        // The parish of one of the person's groups opens their contact details, and no one else's.
        self::assertSame('056 111 11 11', $this->details($anna, $scoped)->contact?->businessPhone);
        self::assertNull($this->details($bruno, $scoped)->contact);
        self::assertNull($this->details($anna, $elsewhere)->contact);
        self::assertTrue($this->directory->mayReadContact($scoped, $anna));
        self::assertFalse($this->directory->mayReadContact($scoped, $bruno));
        // The whole tenant opens every person's.
        self::assertTrue($this->directory->mayReadContact($this->admin, $bruno));
        // A person reads their own.
        $own = (int) $this->app->make(Accounts::class)->find($this->reader)?->personId;
        self::assertTrue($this->directory->mayReadContact($this->reader, $own));
        self::assertNotNull($this->details($own, $this->reader)->contact);
        self::assertFalse($this->directory->mayReadContact($this->reader, $anna));
        self::assertTrue($this->directory->mayMaintain($this->admin));
        self::assertFalse($this->directory->mayMaintain($scoped));
    }

    #[Requirement('FR-DIR-016')]
    #[Requirement('FR-DIR-005')]
    #[Requirement('FR-DIR-004')]
    public function test_the_views_show_who_is_listed_and_the_archive_shows_who_is_archived(): void
    {
        $this->add(new PersonDraft('Anna', 'Zürcher'));
        $hidden = $this->add(new PersonDraft('Hanna', 'Hidden', visibility: new Visibility(false)));
        $this->add(new PersonDraft('Otto', 'Old', archived: true));

        $everyone = $this->names(new DirectoryQuery, $this->reader);
        self::assertContains('Anna Zürcher', $everyone);
        self::assertNotContains('Hanna Hidden', $everyone);
        self::assertNotContains('Otto Old', $everyone);
        // Who maintains the directory finds the person not listed internally, to change it.
        self::assertContains('Hanna Hidden', $this->names(new DirectoryQuery));
        self::assertNotNull($this->directory->details($hidden, $this->admin));
        self::assertSame(['Otto Old'], $this->names(new DirectoryQuery(DirectoryView::Archive), $this->reader));
    }

    #[Requirement('FR-DIR-018')]
    #[Requirement('FR-DIR-019')]
    #[Requirement('FR-DIR-022')]
    public function test_a_view_is_sorted_narrowed_and_paged(): void
    {
        $group = $this->groups->add('Chor', null, null, $this->admin);
        self::assertIsInt($group);
        $this->add(new PersonDraft('Anna', 'Zürcher', 'ANZ', function: 'Sakristanin', groups: [$group]));
        $this->add(new PersonDraft('Bruno', 'Müller-Brunner', function: 'Organist'));
        $this->add(new PersonDraft('Carla', 'Ammann', function: 'Leitende Sakristanin', groups: [$group]));
        $this->add(new PersonDraft('Dora', 'Ammann'));

        $byName = new DirectoryQuery(name: 'Ammann');
        self::assertSame(['Carla Ammann', 'Dora Ammann'], $this->names($byName));
        self::assertSame(['Dora Ammann', 'Carla Ammann'], $this->names(new DirectoryQuery(sort: DirectorySort::GivenName, descending: true, name: 'Ammann')));
        self::assertSame(['Bruno Müller-Brunner'], $this->names(new DirectoryQuery(name: 'brunner')));
        self::assertSame(['Anna Zürcher'], $this->names(new DirectoryQuery(name: 'anz')));
        self::assertSame(['Carla Ammann'], $this->names(new DirectoryQuery(name: 'carla amm')));
        self::assertSame([], $this->names(new DirectoryQuery(name: '%')));
        self::assertSame(['Carla Ammann', 'Anna Zürcher'], $this->names(new DirectoryQuery(function: 'sakristanin')));
        self::assertSame(['Carla Ammann', 'Anna Zürcher'], $this->names(new DirectoryQuery(group: $group)));
        self::assertSame(['Carla Ammann', 'Anna Zürcher'], $this->names(new DirectoryQuery(DirectoryView::Grouped, group: $group)));
        self::assertSame([], $this->names(new DirectoryQuery(DirectoryView::Grouped)));
        // A function sorts with the persons without one last.
        $byFunction = $this->names(new DirectoryQuery(sort: DirectorySort::Function));
        self::assertSame(['Carla Ammann', 'Bruno Müller-Brunner', 'Anna Zürcher', 'Dora Ammann'], array_values(array_intersect($byFunction, ['Carla Ammann', 'Bruno Müller-Brunner', 'Anna Zürcher', 'Dora Ammann'])));

        $page = $this->directory->page(new DirectoryQuery(name: 'Ammann', page: 2, size: 1), $this->admin);
        self::assertSame([2, 1, 2, 2], [$page->total, $page->size, $page->page, $page->lastPage()]);
        self::assertSame('Dora Ammann', $page->people[0]->name->display());
        $beyond = $this->directory->page(new DirectoryQuery(name: 'Ammann', page: 9, size: 1), $this->admin);
        self::assertSame(2, $beyond->page);
        self::assertSame(Directory::MAX_PAGE_SIZE, $this->directory->page(new DirectoryQuery(size: 10_000), $this->admin)->size);
        $numbers = array_map(static fn (PersonDetails $person): int => $person->number, $this->directory->page(new DirectoryQuery(sort: DirectorySort::Number, descending: true), $this->admin)->people);
        $sorted = $numbers;
        rsort($sorted);
        self::assertSame($sorted, $numbers);
    }

    #[Requirement('FR-DIR-005')]
    #[Requirement('FR-DIR-027')]
    #[Requirement('FR-DIR-028')]
    public function test_archiving_changes_the_flag_and_nothing_else_and_can_be_undone(): void
    {
        $group = $this->groups->add('Chor', null, null, $this->admin);
        self::assertIsInt($group);
        $anna = $this->add(new PersonDraft('Anna', 'Zürcher', groups: [$group]));

        $this->directory->setArchived($anna, true, $this->admin);
        $this->directory->setArchived($anna, true, $this->admin);
        self::assertTrue($this->details($anna, $this->admin)->archived);
        self::assertSame([$group], $this->details($anna, $this->admin)->groups);
        self::assertSame([], $this->directory->groupAddresses($group, $this->admin));
        $this->directory->setArchived($anna, false, $this->admin);
        self::assertFalse($this->details($anna, $this->admin)->archived);
        self::assertSame(['people.added', 'people.archived', 'people.restored'], array_map(static fn (AuditRecord $record): string => $record->action, $this->audited('people.')));
        $this->expectException(InvalidArgumentException::class);
        $this->directory->setArchived(999_999, true, $this->admin);
    }

    #[Requirement('FR-DIR-025')]
    public function test_contact_details_change_alone_and_a_change_without_effect_is_not_recorded(): void
    {
        $anna = $this->add(new PersonDraft('Anna', 'Zürcher', function: 'Sakristanin'));

        self::assertNull($this->directory->changeContact($anna, new ContactDetails(privateMobile: '079 123 45 67', emails: ['anna@example.ch']), $this->admin));
        self::assertNull($this->directory->changeContact($anna, new ContactDetails(privateMobile: ' 079 123 45 67 ', emails: ['anna@example.ch']), $this->admin));
        $refused = $this->directory->changeContact($anna, new ContactDetails(emails: ['nope']), $this->admin);

        self::assertInstanceOf(PersonRefusal::class, $refused);
        $card = $this->details($anna, $this->admin);
        self::assertSame(['079 123 45 67', ['anna@example.ch'], 'Sakristanin'], [$card->contact?->privateMobile, $card->contact?->emails, $card->function]);
        $records = $this->audited('people.contact');
        self::assertCount(1, $records);
        self::assertSame(['fields' => ['privateMobile', 'emails']], $records[0]->after);
        $this->expectException(InvalidArgumentException::class);
        $this->directory->changeContact(999_999, new ContactDetails, $this->admin);
    }

    #[Requirement('FR-DIR-026')]
    public function test_a_draft_resembles_persons_by_name_or_by_address(): void
    {
        $anna = $this->add(new PersonDraft('Anna', 'Müller', contact: new ContactDetails(emails: ['family@example.ch'])));
        $this->add(new PersonDraft('Bruno', 'Beispiel', contact: new ContactDetails(emails: ['Bruno@Example.ch'])));

        $candidates = $this->directory->duplicates(new PersonDraft('andrea', 'Muller', contact: new ContactDetails(emails: [' bruno@example.ch '])));
        self::assertSame([['Bruno Beispiel', DuplicateCandidate::BY_EMAIL], ['Anna Müller', DuplicateCandidate::BY_NAME]], array_map(static fn (DuplicateCandidate $candidate): array => [$candidate->name->display(), $candidate->reason], $candidates));
        self::assertSame([], $this->directory->duplicates(new PersonDraft('Anna', 'Müller'), $anna));
        self::assertSame([], $this->directory->duplicates(new PersonDraft('Zora', '-', contact: new ContactDetails(emails: ['', ' ']))));
    }

    #[Requirement('FR-DIR-031')]
    #[Requirement('NFR-PRIV-005')]
    public function test_a_public_channel_shows_only_who_its_flag_allows_with_the_published_profession(): void
    {
        $this->add(new PersonDraft('Anna', 'Zürcher', profession: 'Theologin', contact: new ContactDetails('056 111 11 11'), visibility: new Visibility(true, true, false)));
        $this->add(new PersonDraft('Bruno', 'Beispiel', visibility: new Visibility(true, false, true)));
        $this->add(new PersonDraft('Otto', 'Old', visibility: new Visibility(true, true, true), archived: true));

        self::assertSame([['name' => 'Anna Zürcher', 'profession' => 'Theologin']], array_map(static fn (PublicPerson $person): array => array_diff_key($person->toArray(), ['id' => true]), $this->directory->published(PublicChannel::PublicListing)));
        self::assertSame(['Bruno Beispiel'], array_map(static fn (PublicPerson $person): string => $person->name->display(), $this->directory->published(PublicChannel::Website)));
    }

    #[Requirement('FR-DIR-014')]
    public function test_a_group_is_written_to_at_the_first_address_of_each_member_the_reader_may_read(): void
    {
        $group = $this->groups->add('Chor', null, null, $this->admin);
        self::assertIsInt($group);
        $this->add(new PersonDraft('Anna', 'Zürcher', contact: new ContactDetails(emails: ['anna@example.ch', 'az@example.ch']), groups: [$group]));
        $this->add(new PersonDraft('Bruno', 'Beispiel', contact: new ContactDetails(emails: ['anna@example.ch']), groups: [$group]));
        $this->add(new PersonDraft('Carla', 'Ammann', groups: [$group]));

        self::assertSame(['anna@example.ch'], $this->directory->groupAddresses($group, $this->admin));
        self::assertSame([], $this->directory->groupAddresses($group, $this->reader));
    }
}
