<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Application\ListKeeping;
use App\Modules\Lists\Contracts\BuiltInList;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListGroups;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\Lists\Contracts\SavedListProblem;
use App\Modules\Lists\Contracts\SavedListRefusal;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Lists\Contracts\WeeklyAgenda;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Modules\Lists\Infrastructure\SavedListTable;
use App\Modules\Lists\Infrastructure\ShippedListNames;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogKind;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Saved lists, the built-in lists and what an account marks (ADR-0079). It is 22 December 2026,
 * 09:00 UTC. Anna and Ben are users, Ada administers the tenant.
 */
#[CoversClass(ListKeeping::class)]
#[CoversClass(SavedListTable::class)]
#[CoversClass(ShippedListNames::class)]
#[CoversClass(ListsServiceProvider::class)]
final class SavedListsTest extends TestCase
{
    use TenantDatabases;

    private SavedLists $lists;

    private ListMarks $marks;

    private ListReader $anna;

    private ListReader $ben;

    private ListReader $ada;

    private int $parish;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-22 09:00:00 UTC')));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
        $this->lists = $this->app->make(SavedLists::class);
        $this->marks = $this->app->make(ListMarks::class);
        [$this->anna, $this->ben, $this->ada] = [$this->reader(false), $this->reader(false), $this->reader(true)];
    }

    private function reader(bool $administers): ListReader
    {
        $account = AccountFactory::new()->create();

        return new ListReader($account->id, $account->person_id, $administers);
    }

    private static function definition(string $title = 'Advent'): ListDefinition
    {
        return new ListDefinition([BookingKind::Event], [new ListCriterion('title', Operator::Contains, [$title])]);
    }

    private function details(string $name, ListVisibility $visibility = ListVisibility::AllUsers, ?ListDefinition $definition = null, ?string $description = null, ?int $group = null, ?int $printChannel = null): ListDetails
    {
        return new ListDetails($name, $description, $group, $visibility, $definition ?? self::definition(), $printChannel);
    }

    private function added(ListReader $reader, string $name, ListVisibility $visibility = ListVisibility::AllUsers): int
    {
        $id = $this->lists->add($reader, $this->details($name, $visibility));
        self::assertIsInt($id);

        return $id;
    }

    /** @return list<string> the lists a reader sees, each by its name or, for a built-in one, its key */
    private function seen(ListReader $reader): array
    {
        return array_map(static fn (SavedList $list): string => $list->name ?? '#'.$list->builtIn?->value, $this->lists->visible($reader));
    }

    private function builtIn(BuiltInList $which): SavedList
    {
        foreach ($this->lists->visible($this->ada) as $list) {
            if ($list->builtIn === $which) {
                return $list;
            }
        }
        self::fail("No built-in list {$which->value}.");
    }

    private static function problem(int|SavedListRefusal|null $answer): ?SavedListProblem
    {
        return $answer instanceof SavedListRefusal ? $answer->problem : null;
    }

    /** @return list<array{string, mixed, mixed}> */
    private function audited(): array
    {
        $records = array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records, static fn (AuditRecord $record): bool => str_starts_with($record->action, 'lists.'));

        return array_values(array_reverse(array_map(static fn (AuditRecord $record): array => [$record->action, $record->before, $record->after], $records)));
    }

    /** @param array<string, mixed> $values */
    private function booking(array $values): int
    {
        return (int) DB::table('bookings')->insertGetId($values + ['kind' => 'event', 'created_by' => 999, 'created_at' => '2026-11-01 08:00:00', 'last_changed_by' => 999, 'last_changed_at' => '2026-11-01 08:00:00']);
    }

    #[Requirement('FR-LST-028')]
    #[Requirement('FR-LST-029')]
    #[Requirement('FR-LST-030')]
    public function test_a_tenant_has_the_built_in_lists_once_and_one_per_parish(): void
    {
        $shipped = ['#everything_current', '#current_events', '#current_rentals', '#current_blocked_periods', '#my_bookings', '#parish'];

        self::assertSame($shipped, $this->seen($this->anna));
        self::assertSame($shipped, $this->seen($this->anna));
        self::assertSame(6, DB::table('saved_lists')->count());
        self::assertSame($this->parish, $this->builtIn(BuiltInList::Parish)->parish);
        self::assertSame([], $this->audited(), 'Shipping the lists is no change of a user.');

        // A parish created later gets its list; nothing else changes.
        $second = $this->app->make(Parishes::class)->add('Baden', 'BAD');
        self::assertSame([...$shipped, '#parish'], $this->seen($this->anna));
        self::assertSame([$this->parish, $second], array_values(array_filter(array_map(static fn (SavedList $list): ?int => $list->parish, $this->lists->visible($this->anna)))));

        $everything = $this->lists->fallback($this->anna);
        self::assertSame(BuiltInList::EverythingCurrent, $everything->builtIn);
        self::assertNull($everything->owner);
        self::assertNull($everything->name);
        self::assertFalse($everything->changeable);
    }

    #[Requirement('FR-LST-028')]
    #[Requirement('FR-LST-029')]
    #[Requirement('FR-LST-030')]
    public function test_the_built_in_lists_return_what_is_current_of_their_kind_parish_or_reader(): void
    {
        $past = $this->booking(['title' => 'Gestern', 'starts_at' => '2026-12-21 18:00:00', 'ends_at' => '2026-12-21 19:00:00']);
        $today = $this->booking(['title' => 'Heute früh', 'starts_at' => '2026-12-22 06:00:00', 'ends_at' => '2026-12-22 07:00:00', 'organizer_person_id' => $this->anna->person]);
        $rental = $this->booking(['kind' => 'rental', 'title' => 'Miete', 'starts_at' => '2026-12-28 13:00:00', 'ends_at' => '2026-12-28 17:00:00']);
        $block = $this->booking(['kind' => 'blocked_period', 'title' => 'Umbau', 'starts_at' => '2026-12-01 00:00:00', 'ends_at' => '2027-01-10 00:00:00']);
        DB::table('booking_parishes')->insert([['booking_id' => $past, 'parish_id' => $this->parish], ['booking_id' => $rental, 'parish_id' => $this->parish]]);
        DB::table('booking_contributors')->insert(['booking_id' => $past, 'person_id' => $this->ben->person]);
        $evaluation = $this->app->make(ListEvaluation::class);
        $found = function (BuiltInList $which, ListReader $reader) use ($evaluation): array {
            $definition = $this->builtIn($which)->definition;
            self::assertNotNull($definition);

            return $evaluation->page($definition, 0, 50, new ListView($reader->person));
        };

        self::assertSame([$block, $today, $rental], $found(BuiltInList::EverythingCurrent, $this->anna), 'What ended yesterday is not current; what ended today is.');
        self::assertSame([$today], $found(BuiltInList::CurrentEvents, $this->anna));
        self::assertSame([$rental], $found(BuiltInList::CurrentRentals, $this->anna));
        self::assertSame([$block], $found(BuiltInList::CurrentBlockedPeriods, $this->anna));
        self::assertSame([$rental], $found(BuiltInList::Parish, $this->anna));
        // One list, a result per reader (FR-LST-029); it is not limited to what is current.
        self::assertSame([$today], $found(BuiltInList::MyBookings, $this->anna));
        self::assertSame([$past], $found(BuiltInList::MyBookings, $this->ben));
        self::assertSame([], $found(BuiltInList::MyBookings, $this->ada));
    }

    #[Requirement('FR-LST-031')]
    public function test_a_built_in_list_is_never_changed_or_deleted_but_an_administrator_may_hide_it(): void
    {
        $rentals = $this->builtIn(BuiltInList::CurrentRentals)->id;

        self::assertSame(SavedListProblem::BuiltIn, $this->lists->delete($this->ada, $rentals));
        self::assertSame(SavedListProblem::BuiltIn, self::problem($this->lists->change($this->ada, $rentals, $this->details('Mieten'))));
        self::assertSame(SavedListProblem::BuiltIn, $this->lists->setArchived($this->ada, $rentals, true));
        self::assertSame(SavedListProblem::BuiltIn, $this->lists->transfer($this->ada, $rentals, $this->ada->account));
        self::assertSame(SavedListProblem::NotAllowed, $this->lists->setHidden($this->anna, $rentals, true));

        self::assertNull($this->lists->setHidden($this->ada, $rentals, true));
        self::assertNull($this->lists->setHidden($this->ada, $rentals, true));
        self::assertNotContains('#current_rentals', $this->seen($this->anna));
        self::assertNull($this->lists->find($this->anna, $rentals));
        self::assertSame(SavedListProblem::NotAvailable, $this->lists->setHidden($this->anna, $rentals, false));
        self::assertTrue($this->lists->find($this->ada, $rentals)?->hidden);
        self::assertNull($this->lists->setHidden($this->ada, $rentals, false));
        self::assertContains('#current_rentals', $this->seen($this->anna));
        self::assertSame([['lists.hidden', null, null], ['lists.shown', null, null]], $this->audited());
        // Only a built-in list is hidden; another list has its visibility.
        self::assertSame(SavedListProblem::NotAllowed, $this->lists->setHidden($this->ada, $this->added($this->ada, 'Eigene'), true));
    }

    #[Requirement('FR-LST-019')]
    #[Requirement('FR-LST-020')]
    public function test_a_list_is_seen_by_all_by_its_owner_or_by_administrators(): void
    {
        $open = $this->added($this->anna, 'Offen');
        $private = $this->added($this->anna, 'Privat', ListVisibility::Private);
        $internal = $this->added($this->ada, 'Intern', ListVisibility::AdministratorsOnly);
        $own = static fn (array $names): array => array_values(array_filter($names, static fn (string $name): bool => ! str_starts_with($name, '#')));

        self::assertSame(['Offen', 'Privat'], $own($this->seen($this->anna)));
        self::assertSame(['Offen'], $own($this->seen($this->ben)));
        self::assertSame(['Offen', 'Intern'], $own($this->seen($this->ada)), 'A private list of another user is hidden from an administrator too.');
        self::assertNull($this->lists->find($this->ada, $private));
        self::assertNull($this->lists->find($this->ben, $internal));
        self::assertNull($this->lists->find($this->anna, 999_999));
        self::assertSame(ListVisibility::AllUsers, $this->lists->find($this->ben, $open)?->visibility);

        // Changing the visibility takes effect at once, on the same list.
        self::assertNull($this->lists->change($this->anna, $private, $this->details('Privat')));
        self::assertSame($private, $this->lists->find($this->ben, $private)?->id);
        // A list of somebody else is answered as a list that does not exist.
        self::assertSame(SavedListProblem::NotAvailable, self::problem($this->lists->change($this->ben, $internal, $this->details('Intern'))));
        self::assertSame(SavedListProblem::NotAvailable, $this->lists->delete($this->ben, $internal));
        self::assertSame(SavedListProblem::NotAvailable, self::problem($this->lists->duplicate($this->ben, $internal, 'Kopie')));
    }

    #[Requirement('FR-LST-020')]
    #[Requirement('FR-LST-027')]
    public function test_its_owner_and_an_administrator_change_a_list(): void
    {
        $open = $this->added($this->anna, 'Offen');

        self::assertTrue($this->lists->find($this->anna, $open)?->changeable);
        self::assertTrue($this->lists->find($this->ada, $open)?->changeable);
        self::assertFalse($this->lists->find($this->ben, $open)?->changeable);
        self::assertSame($this->anna->account, $this->lists->find($this->ben, $open)?->owner);
        self::assertSame(SavedListProblem::NotAllowed, self::problem($this->lists->change($this->ben, $open, $this->details('Bens'))));
        self::assertSame(SavedListProblem::NotAllowed, $this->lists->delete($this->ben, $open));
        self::assertSame(SavedListProblem::NotAllowed, $this->lists->setArchived($this->ben, $open, true));
        self::assertNull($this->lists->change($this->ada, $open, $this->details('Offen für alle')));
        // Only its owner makes a list private; only an administrator keeps one for administrators.
        self::assertSame(SavedListProblem::NotAllowed, self::problem($this->lists->change($this->ada, $open, $this->details('Offen für alle', ListVisibility::Private))));
        self::assertSame(SavedListProblem::NotAllowed, self::problem($this->lists->change($this->anna, $open, $this->details('Offen für alle', ListVisibility::AdministratorsOnly))));
        self::assertSame(SavedListProblem::NotAllowed, self::problem($this->lists->add($this->anna, $this->details('Intern', ListVisibility::AdministratorsOnly))));

        // Only an administrator moves a list to another owner, who must exist.
        self::assertSame(SavedListProblem::NotAllowed, $this->lists->transfer($this->anna, $open, $this->ben->account));
        self::assertSame(SavedListProblem::NotAllowed, $this->lists->transfer($this->ada, $open, 999_999));
        self::assertNull($this->lists->transfer($this->ada, $open, $this->ben->account));
        self::assertNull($this->lists->transfer($this->ada, $open, $this->ben->account));
        self::assertSame($this->ben->account, $this->lists->find($this->anna, $open)?->owner);
        self::assertFalse($this->lists->find($this->anna, $open)?->changeable);
        self::assertNull($this->lists->delete($this->ben, $open));
        self::assertNull($this->lists->find($this->ben, $open));
    }

    #[Requirement('FR-LST-001')]
    #[Requirement('FR-LST-025')]
    #[Requirement('FR-LST-026')]
    #[Requirement('FR-LST-027')]
    public function test_a_list_keeps_every_part_and_changes_one_without_the_others(): void
    {
        $group = $this->app->make(ListGroups::class)->groups()[2]->id;
        $id = $this->lists->add($this->anna, $this->details("  Advent \t Lieder ", ListVisibility::Private, self::definition('Lied'), '  Für den Chor  ', $group));
        self::assertIsInt($id);
        $list = $this->lists->find($this->anna, $id);

        self::assertNotNull($list);
        self::assertSame(['Advent Lieder', 'Für den Chor', $group, ListVisibility::Private, $this->anna->account, false, false], [$list->name, $list->description, $list->group, $list->visibility, $list->owner, $list->archived, $list->hidden]);
        self::assertEquals(self::definition('Lied'), $list->definition);
        self::assertSame('2026-12-22 09:00', $list->changedAt->format('Y-m-d H:i'));

        // One part changes, the others stay; the last change moves.
        DB::table('saved_lists')->where('id', $id)->update(['updated_at' => '2026-12-01 08:00:00']);
        self::assertSame('2026-12-01', $this->lists->find($this->anna, $id)?->changedAt->format('Y-m-d'));
        self::assertNull($this->lists->change($this->anna, $id, $this->details('Advent Lieder', ListVisibility::Private, self::definition('Lied'), null, $group)));
        $changed = $this->lists->find($this->anna, $id);
        self::assertNotNull($changed);
        self::assertSame(['Advent Lieder', null, $group], [$changed->name, $changed->description, $changed->group]);
        self::assertEquals($list->definition, $changed->definition);
        self::assertSame('2026-12-22', $changed->changedAt->format('Y-m-d'));

        // A list without a group is filed under none, which is shown as "Other".
        self::assertNull($this->lists->find($this->anna, $this->added($this->anna, 'Ohne Gruppe'))?->group);
        self::assertSame([
            ['lists.added', null, ['name' => 'Advent Lieder', 'description' => 'Für den Chor', 'list_group_id' => $group, 'visibility' => 'private']],
            ['lists.changed', ['description' => 'Für den Chor'], ['description' => null, 'definition_changed' => false]],
            ['lists.added', null, ['name' => 'Ohne Gruppe', 'description' => null, 'list_group_id' => null, 'visibility' => 'all_users']],
        ], $this->audited());
    }

    #[Requirement('FR-LST-024')]
    #[Requirement('FR-LST-025')]
    #[Requirement('FR-LST-026')]
    public function test_a_name_is_unique_in_the_tenant_and_the_other_entries_are_checked(): void
    {
        $id = $this->added($this->anna, 'Advent');
        $this->added($this->ben, 'Bens Liste', ListVisibility::Private);
        $groups = $this->app->make(ListGroups::class);
        $closed = $groups->groups()[3]->id;
        $groups->setActive($closed, false);

        self::assertSame(SavedListProblem::NameTaken, self::problem($this->lists->add($this->ben, $this->details('  ADVENT '))));
        self::assertSame(SavedListProblem::NameTaken, self::problem($this->lists->add($this->anna, $this->details('bens liste'))), 'Also the name of a list the user cannot see.');
        self::assertSame(SavedListProblem::NameTaken, self::problem($this->lists->add($this->anna, $this->details('Aktuelle Veranstaltungen'))), 'The name of a built-in list in any shipped language.');
        self::assertSame(SavedListProblem::NameTaken, self::problem($this->lists->add($this->anna, $this->details('Current bookings: St. Martin'))));
        self::assertNull($this->lists->change($this->anna, $id, $this->details(' Advent ')), 'Its own name.');
        self::assertSame(SavedListProblem::InvalidName, self::problem($this->lists->add($this->anna, $this->details('   '))));
        self::assertSame(SavedListProblem::InvalidName, self::problem($this->lists->add($this->anna, $this->details(str_repeat('a', 101)))));
        self::assertSame(SavedListProblem::InvalidDescription, self::problem($this->lists->add($this->anna, $this->details('Lang', description: str_repeat('a', 201)))));
        self::assertSame(SavedListProblem::UnknownGroup, self::problem($this->lists->add($this->anna, $this->details('Gruppe', group: 999_999))));
        self::assertSame(SavedListProblem::UnknownGroup, self::problem($this->lists->add($this->anna, $this->details('Gruppe', group: $closed))), 'A deactivated group takes no new list.');

        self::assertSame('Neu', $this->lists->freeName(' Neu '));
        self::assertSame('advent 2', $this->lists->freeName('advent'));
        $this->added($this->anna, 'Advent 2');
        self::assertSame('Advent 3', $this->lists->freeName('Advent'));
        self::assertSame('List', $this->lists->freeName('  '));
        self::assertSame(94, mb_strlen($this->lists->freeName(str_repeat('ä', 150))));
    }

    #[Requirement('FR-LST-010')]
    #[Requirement('FR-SRC-013')]
    public function test_a_definition_is_checked_when_it_is_saved_and_kept_when_it_stays(): void
    {
        $mixed = new ListDefinition([BookingKind::Event, BookingKind::Rental], [new ListCriterion('title', Operator::Contains, ['a']), new ListCriterion('status', Operator::IsOneOf, ['planned'])]);
        $refusal = $this->lists->add($this->anna, $this->details('Gemischt', definition: $mixed));

        self::assertInstanceOf(SavedListRefusal::class, $refusal);
        self::assertSame(SavedListProblem::Definition, $refusal->problem);
        self::assertSame([[1, DefinitionFault::NotApplicable]], array_map(static fn ($row): array => [$row->row, $row->fault], $refusal->rows));
        self::assertSame(6, DB::table('saved_lists')->count(), 'Nothing was stored.');

        // An entry deactivated later does not break the list, nor a change that leaves the definition alone.
        $id = $this->lists->add($this->anna, $this->details('Thema', definition: new ListDefinition([BookingKind::Event], [new ListCriterion('topic', Operator::IsEmpty)])));
        self::assertIsInt($id);
        $catalog = $this->app->make(CriteriaCatalog::class);
        $catalog->setActive($catalog->meaning('topic')?->id ?? 0, false);
        $kept = $this->lists->find($this->anna, $id)?->definition;
        self::assertNotNull($kept);
        self::assertNull($this->lists->change($this->anna, $id, $this->details('Themenlos', definition: $kept)));
        self::assertSame(SavedListProblem::Definition, self::problem($this->lists->change($this->anna, $id, $this->details('Themenlos', definition: new ListDefinition([BookingKind::Event], [new ListCriterion('topic', Operator::IsNotEmpty)])))));
        self::assertSame(SavedListProblem::Definition, self::problem($this->lists->add($this->anna, $this->details('Neu', definition: $kept))));

        // A document nobody can read is shown as a list without a definition.
        DB::table('saved_lists')->where('id', $id)->update(['definition' => '{"version":7}']);
        self::assertNull($this->lists->find($this->anna, $id)?->definition);
        self::assertSame(SavedListProblem::NotAvailable, self::problem($this->lists->duplicate($this->anna, $id, 'Kopie')));
    }

    #[Requirement('FR-LST-035')]
    public function test_a_duplicate_is_a_private_list_of_its_maker_under_a_free_name(): void
    {
        $group = $this->app->make(ListGroups::class)->groups()[1]->id;
        $source = $this->lists->add($this->anna, $this->details('Advent', description: 'Für alle', group: $group));
        self::assertIsInt($source);
        $this->marks->setFavourite($this->anna, $source, true);

        $copy = $this->lists->duplicate($this->ben, $source, 'Advent');
        $second = $this->lists->duplicate($this->ben, $source, 'Advent');
        self::assertIsInt($copy);
        self::assertIsInt($second);
        $list = $this->lists->find($this->ben, $copy);
        self::assertNotNull($list);
        self::assertSame(['Advent 2', 'Für alle', $group, ListVisibility::Private, $this->ben->account], [$list->name, $list->description, $list->group, $list->visibility, $list->owner]);
        self::assertEquals(self::definition(), $list->definition);
        self::assertSame('Advent 3', $this->lists->find($this->ben, $second)?->name);
        self::assertNull($this->lists->find($this->anna, $copy));
        self::assertSame([], $this->marks->favourites($this->ben), 'No mark is copied.');

        // A built-in list is duplicated with the definition it ships with.
        $mine = $this->lists->duplicate($this->anna, $this->builtIn(BuiltInList::MyBookings)->id, 'Meine (Kopie)');
        self::assertIsInt($mine);
        self::assertSame([ListCriterion::READER], $this->lists->find($this->anna, $mine)?->definition?->criteria[0]->values);
        self::assertNull($this->lists->find($this->anna, $mine)?->builtIn);
        self::assertSame(['lists.duplicated', null, ['source' => $source]], $this->audited()[1]);
    }

    #[Requirement('FR-LST-040')]
    public function test_an_archived_list_keeps_everything_and_comes_back(): void
    {
        $id = $this->added($this->anna, 'Alt');
        $this->marks->setFavourite($this->ben, $id, true);

        self::assertNull($this->lists->setArchived($this->anna, $id, true));
        self::assertNull($this->lists->setArchived($this->anna, $id, true));
        self::assertTrue($this->lists->find($this->ben, $id)?->archived);
        self::assertSame([$id], $this->marks->favourites($this->ben));
        self::assertEquals(self::definition(), $this->lists->find($this->ben, $id)?->definition);
        self::assertNull($this->lists->setArchived($this->ada, $id, false));
        self::assertFalse($this->lists->find($this->ben, $id)?->archived);
        self::assertSame(['lists.added', 'lists.archived', 'lists.restored'], array_column($this->audited(), 0));
        self::assertSame('2026-12-22 09:00', $this->lists->find($this->ben, $id)?->changedAt->format('Y-m-d H:i'));
    }

    #[Requirement('FR-LST-021')]
    #[Requirement('FR-LST-022')]
    #[Requirement('FR-LST-023')]
    #[Requirement('FR-LST-036')]
    #[Requirement('FR-USR-017')]
    public function test_favourites_main_list_and_weekly_agenda_belong_to_the_account(): void
    {
        $open = $this->added($this->anna, 'Offen');
        $private = $this->added($this->anna, 'Privat', ListVisibility::Private);
        $events = $this->builtIn(BuiltInList::CurrentEvents)->id;

        self::assertSame([], $this->marks->favourites($this->anna));
        self::assertTrue($this->marks->setFavourite($this->anna, $open, true));
        self::assertTrue($this->marks->setFavourite($this->anna, $open, true));
        self::assertTrue($this->marks->setFavourite($this->anna, $events, true));
        self::assertTrue($this->marks->setFavourite($this->ben, $open, true));
        self::assertFalse($this->marks->setFavourite($this->ben, $private, true), 'A list the user may not see.');
        self::assertSame([$events, $open], $this->marks->favourites($this->anna), 'In the order of the lists.');
        self::assertTrue($this->marks->setFavourite($this->anna, $events, false));
        self::assertSame([$open], $this->marks->favourites($this->anna));
        self::assertSame([$open], $this->marks->favourites($this->ben));

        // A mark survives a change of the list and hides while the user may not see the list.
        self::assertNull($this->lists->change($this->anna, $open, $this->details('Nur meine', ListVisibility::Private, self::definition('Chor'))));
        self::assertSame([$open], $this->marks->favourites($this->anna));
        self::assertSame([], $this->marks->favourites($this->ben));
        self::assertNull($this->lists->change($this->anna, $open, $this->details('Nur meine')));
        self::assertSame([$open], $this->marks->favourites($this->ben));

        // At most one main list; a new choice replaces the old one.
        self::assertNull($this->marks->mainList($this->anna));
        self::assertTrue($this->marks->setMainList($this->anna, $open));
        self::assertTrue($this->marks->setMainList($this->anna, $private));
        self::assertSame($private, $this->marks->mainList($this->anna));
        self::assertNull($this->marks->mainList($this->ben));
        self::assertFalse($this->marks->setMainList($this->ben, $private));
        self::assertTrue($this->marks->setMainList($this->anna, null));
        self::assertNull($this->marks->mainList($this->anna));

        // The weekly agenda: all bookings, the main list, or one list the user may see.
        self::assertEquals(new WeeklyAgenda(WeeklyAgenda::MAIN), $this->marks->weeklyAgenda($this->anna));
        self::assertTrue($this->marks->setWeeklyAgenda($this->anna, new WeeklyAgenda(WeeklyAgenda::ALL)));
        self::assertEquals(new WeeklyAgenda(WeeklyAgenda::ALL), $this->marks->weeklyAgenda($this->anna));
        self::assertTrue($this->marks->setWeeklyAgenda($this->ben, new WeeklyAgenda(WeeklyAgenda::LIST, $open)));
        self::assertEquals(new WeeklyAgenda(WeeklyAgenda::LIST, $open), $this->marks->weeklyAgenda($this->ben));
        self::assertFalse($this->marks->setWeeklyAgenda($this->ben, new WeeklyAgenda(WeeklyAgenda::LIST, $private)));
        self::assertNull($this->lists->change($this->anna, $open, $this->details('Nur meine', ListVisibility::Private, self::definition('Chor'))));
        self::assertEquals(new WeeklyAgenda(WeeklyAgenda::ALL), $this->marks->weeklyAgenda($this->ben));
        self::assertNull($this->lists->change($this->anna, $open, $this->details('Nur meine')));
        self::assertEquals(new WeeklyAgenda(WeeklyAgenda::LIST, $open), $this->marks->weeklyAgenda($this->ben));
        self::assertFalse($this->marks->setWeeklyAgenda($this->ben, new WeeklyAgenda(WeeklyAgenda::LIST)));
        self::assertFalse($this->marks->setWeeklyAgenda($this->ben, new WeeklyAgenda('sometimes')));
        self::assertTrue($this->marks->setMainList($this->ben, $open));

        // Deleting a list removes its marks.
        self::assertNull($this->lists->delete($this->anna, $open));
        self::assertSame([], $this->marks->favourites($this->ben));
        self::assertNull($this->marks->mainList($this->ben));
        // An agenda whose list is gone shows all bookings (FR-USR-017 criterion 3, ADR-0097 item 6).
        self::assertEquals(new WeeklyAgenda(WeeklyAgenda::ALL), $this->marks->weeklyAgenda($this->ben));
        self::assertSame(['lists.deleted', ['name' => 'Nur meine', 'visibility' => 'all_users'], null], $this->audited()[6]);
    }

    #[Requirement('FR-LST-027')]
    public function test_nothing_of_a_deleted_account_stays_but_its_shared_lists(): void
    {
        $open = $this->added($this->ben, 'Bens offene');
        $private = $this->added($this->ben, 'Bens private', ListVisibility::Private);
        $this->marks->setFavourite($this->ben, $open, true);
        $this->marks->setMainList($this->ben, $open);
        $this->marks->setColumns($this->ben, $open, ['title']);
        $accounts = $this->app->make(Accounts::class);
        $accounts->deactivate($this->ben->account);
        $accounts->delete($this->ben->account);

        $kept = $this->lists->find($this->anna, $open);
        self::assertNotNull($kept);
        self::assertNull($kept->owner);
        self::assertTrue($this->lists->find($this->ada, $open)?->changeable, 'An administrator takes it over.');
        self::assertFalse(DB::table('saved_lists')->where('id', $private)->exists());
        self::assertSame(0, DB::table('list_favourites')->count());
        self::assertSame(0, DB::table('list_preferences')->count());
        self::assertSame(0, DB::table('list_columns')->count());
        self::assertSame(AccountStatus::Active, $accounts->find($this->anna->account)?->status);
    }

    #[Requirement('FR-LST-063')]
    public function test_an_account_keeps_columns_of_its_own_for_a_list_until_it_takes_them_back(): void
    {
        $list = $this->added($this->anna, 'Advent');
        $private = $this->added($this->anna, 'Nur meine', ListVisibility::Private);
        self::assertNull($this->marks->columns($this->anna, $list));

        self::assertTrue($this->marks->setColumns($this->anna, $list, ['title', 'rooms', 'start']));
        self::assertTrue($this->marks->setColumns($this->ben, $list, ['start']));
        self::assertSame(['title', 'rooms', 'start'], $this->marks->columns($this->anna, $list));
        self::assertSame(['start'], $this->marks->columns($this->ben, $list));
        // The list itself is unchanged, and another list has its own.
        self::assertEquals(self::definition(), $this->lists->find($this->anna, $list)?->definition);
        self::assertNull($this->marks->columns($this->anna, $private));
        self::assertTrue($this->marks->setColumns($this->anna, $list, ['status']));
        self::assertSame(['status'], $this->marks->columns($this->anna, $list));

        // Columns that cannot be shown, none, too many or one twice are refused and change nothing.
        foreach ([[], ['title', 'title'], ['full_text'], ['shoe_size'], array_fill(0, 21, 'title'), [1 => 'title'], [7]] as $refused) {
            self::assertFalse($this->marks->setColumns($this->anna, $list, $refused));
        }
        self::assertSame(['status'], $this->marks->columns($this->anna, $list));
        // A list the reader may not see takes none and answers none.
        self::assertFalse($this->marks->setColumns($this->ben, $private, ['title']));
        self::assertFalse($this->marks->setColumns($this->ben, $private, null));
        self::assertTrue($this->marks->setColumns($this->anna, $private, ['title']));
        self::assertNull($this->marks->columns($this->ben, $private));

        self::assertTrue($this->marks->setColumns($this->anna, $list, null));
        self::assertNull($this->marks->columns($this->anna, $list));
        self::assertSame(['start'], $this->marks->columns($this->ben, $list), 'Taking back is the account\'s own.');
        // The choice goes with its list, and with an account that chose nothing else.
        self::assertNull($this->lists->delete($this->anna, $private));
        self::assertSame(1, DB::table('list_columns')->count());
        $accounts = $this->app->make(Accounts::class);
        $accounts->deactivate($this->ben->account);
        $accounts->delete($this->ben->account);
        $this->lists->visible($this->anna);
        self::assertSame(0, DB::table('list_columns')->count());
    }

    #[Requirement('FR-PUB-054')]
    public function test_a_list_is_filed_under_an_active_print_channel_and_keeps_a_deactivated_one(): void
    {
        $catalogs = $this->app->make(BookingCatalogs::class);
        $bulletin = $catalogs->addEntry(CatalogKind::PrintChannel, 'Pfarreiblatt');
        $letter = $catalogs->addEntry(CatalogKind::PrintChannel, 'Wochenbrief');
        self::assertIsInt($bulletin);
        self::assertIsInt($letter);

        $id = $this->lists->add($this->anna, $this->details('Advent', printChannel: $bulletin));
        self::assertIsInt($id);
        self::assertSame($bulletin, $this->lists->find($this->anna, $id)?->printChannel);
        self::assertSame(SavedListProblem::UnknownPrintChannel, self::problem($this->lists->add($this->anna, $this->details('Fremd', printChannel: 999_999))));

        self::assertNull($catalogs->setActive(CatalogKind::PrintChannel, $bulletin, false));
        self::assertSame(SavedListProblem::UnknownPrintChannel, self::problem($this->lists->add($this->anna, $this->details('Neu', printChannel: $bulletin))), 'A deactivated channel takes no new list.');
        self::assertNull($this->lists->change($this->anna, $id, $this->details('Advent', printChannel: $bulletin)), 'The list keeps the channel it is filed under.');
        self::assertNull($this->lists->change($this->anna, $id, $this->details('Advent', printChannel: $letter)));
        self::assertSame($letter, $this->lists->find($this->anna, $id)?->printChannel);
        self::assertNull($this->lists->change($this->anna, $id, $this->details('Advent')));
        self::assertNull($this->lists->find($this->anna, $id)?->printChannel);
    }
}
