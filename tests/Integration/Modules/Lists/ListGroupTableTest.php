<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Lists\Contracts\ListGroup;
use App\Modules\Lists\Contracts\ListGroupDefault;
use App\Modules\Lists\Contracts\ListGroupProblem;
use App\Modules\Lists\Contracts\ListGroups;
use App\Modules\Lists\Domain\ListGroupRules;
use App\Modules\Lists\Infrastructure\ListGroupTable;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Database\DisplayOrder;
use App\Platform\Localisation\TranslatableFields;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The list groups of a tenant (FR-ADM-020, FR-LST-025, ADR-0076 item 10). */
#[CoversClass(ListGroupTable::class)]
#[CoversClass(ListsServiceProvider::class)]
#[UsesClass(ListGroupRules::class)]
#[UsesClass(ListGroup::class)]
#[UsesClass(DisplayOrder::class)]
final class ListGroupTableTest extends TestCase
{
    use TenantDatabases;

    private ListGroups $groups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->groups = $this->app->make(ListGroups::class);
    }

    /** @return list<string> each group by its name or, for an unnamed default, its key */
    private function names(bool $activeOnly = false): array
    {
        $groups = array_filter($this->groups->groups(), static fn (ListGroup $group): bool => ! $activeOnly || $group->active);

        return array_values(array_map(static fn (ListGroup $group): string => $group->name ?? '#'.$group->default?->value, $groups));
    }

    private function id(string $name): int
    {
        foreach ($this->groups->groups() as $group) {
            if (($group->name ?? '#'.$group->default?->value) === $name) {
                return $group->id;
            }
        }
        self::fail("No {$name}.");
    }

    /** @return list<array{string, ?string, mixed, mixed}> */
    private function audited(): array
    {
        $records = array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records, static fn (AuditRecord $record): bool => str_starts_with($record->action, 'list_groups.'));

        return array_values(array_reverse(array_map(static fn (AuditRecord $record): array => [$record->action, $record->subjectId, $record->before, $record->after], $records)));
    }

    #[Requirement('FR-LST-025')]
    #[Requirement('FR-ADM-020')]
    public function test_a_new_tenant_starts_with_the_shipped_groups_once(): void
    {
        $shipped = array_map(static fn (ListGroupDefault $default): string => '#'.$default->value, ListGroupDefault::cases());

        self::assertSame($shipped, $this->names());
        self::assertSame($shipped, $this->names(true));
        $this->groups->groups();
        self::assertSame(20, DB::table('list_groups')->count());
        self::assertSame([], $this->audited(), 'Shipping the groups is no change of an administrator.');
    }

    #[Requirement('FR-ADM-020')]
    #[Requirement('NFR-SEC-031')]
    public function test_a_group_is_added_after_the_others_and_renamed(): void
    {
        $id = $this->groups->add("  Youth \t work ");

        self::assertIsInt($id);
        self::assertSame('Youth work', $this->names()[20]);
        self::assertNull($this->groups->rename($id, 'Youth'));
        self::assertNull($this->groups->rename($id, 'Youth'));
        self::assertNull($this->groups->rename($this->id('#meetings'), 'Sessions'));
        self::assertSame('Sessions', $this->names()[11]);
        self::assertSame([
            ['list_groups.added', (string) $id, null, ['name' => 'Youth work']],
            ['list_groups.renamed', (string) $id, ['name' => 'Youth work', 'key' => null], ['name' => 'Youth']],
            ['list_groups.renamed', (string) $this->id('Sessions'), ['name' => null, 'key' => 'meetings'], ['name' => 'Sessions']],
        ], $this->audited());
    }

    #[Requirement('FR-ADM-020')]
    public function test_a_name_must_be_given_and_not_taken(): void
    {
        $id = $this->groups->add('Youth');
        self::assertIsInt($id);

        self::assertSame(ListGroupProblem::InvalidName, $this->groups->add('  '));
        self::assertSame(ListGroupProblem::NameTaken, $this->groups->add('YOUTH'));
        self::assertSame(ListGroupProblem::InvalidName, $this->groups->rename($id, str_repeat('a', 101)));
        self::assertSame(ListGroupProblem::NameTaken, $this->groups->rename($this->id('#meetings'), 'youth'));
        // Its own name in another case is not taken by itself.
        self::assertNull($this->groups->rename($id, 'YOUTH'));
        self::assertSame(21, DB::table('list_groups')->count());
    }

    #[Requirement('FR-ADM-020')]
    #[Requirement('FR-LST-025')]
    public function test_a_group_is_deactivated_and_reactivated_but_never_the_one_for_ungrouped_lists(): void
    {
        $catering = $this->id('#catering');

        self::assertNull($this->groups->setActive($catering, false));
        self::assertNull($this->groups->setActive($catering, false));
        self::assertNotContains('#catering', $this->names(true));
        self::assertContains('#catering', $this->names());
        self::assertSame(ListGroupProblem::Needed, $this->groups->setActive($this->id('#other'), false));
        self::assertContains('#other', $this->names(true));
        self::assertNull($this->groups->setActive($this->id('#other'), true));
        self::assertNull($this->groups->setActive($catering, true));
        self::assertContains('#catering', $this->names(true));
        self::assertSame([
            ['list_groups.deactivated', (string) $catering, null, null],
            ['list_groups.reactivated', (string) $catering, null, null],
        ], $this->audited());
    }

    #[Requirement('FR-ADM-020')]
    public function test_the_order_of_the_groups_is_stored(): void
    {
        $second = $this->id('#by_target_group');

        $this->groups->move($second, -1);
        $this->groups->move($second, -1);

        self::assertSame(['#by_target_group', '#all_entries', '#services_and_devotions'], array_slice($this->names(), 0, 3));
        $this->groups->move($this->id('#all_entries'), 1);
        self::assertSame(['#by_target_group', '#services_and_devotions', '#all_entries'], array_slice($this->names(), 0, 3));
        self::assertSame([
            ['list_groups.moved', (string) $second, ['position' => 2], ['position' => 1]],
            ['list_groups.moved', (string) $this->id('#all_entries'), ['position' => 2], ['position' => 3]],
        ], $this->audited());
    }

    #[Requirement('FR-ADM-020')]
    public function test_a_group_that_does_not_exist_cannot_be_changed(): void
    {
        foreach ([fn () => $this->groups->rename(999, 'Youth'), fn () => $this->groups->setActive(999, false), fn () => $this->groups->move(999, 1)] as $change) {
            try {
                $change();
                self::fail('Changed.');
            } catch (InvalidArgumentException $refused) {
                self::assertSame('No list group 999.', $refused->getMessage());
            }
        }
    }

    #[Requirement('NFR-I18N-003')]
    public function test_the_names_of_the_groups_may_be_translated(): void
    {
        $id = $this->groups->add('Youth');
        $field = $this->app->make(TranslatableFields::class)->find('list_group', 'name');

        self::assertSame(ListGroups::NAME_LENGTH, $field?->length);
        self::assertSame('Youth', $field->originals()[$id]);
        self::assertNull($field->originals()[$this->id('#other')]);
        self::assertCount(21, $field->originals());
    }
}
