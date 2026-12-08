<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\People;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\People\Contracts\GroupProblem;
use App\Modules\People\Contracts\ParishPersonGroup;
use App\Modules\People\Contracts\PersonGroup;
use App\Modules\People\Contracts\PersonGroups;
use App\Modules\People\Contracts\TemplateEntry;
use App\Modules\People\Contracts\TenantPersonGroup;
use App\Modules\People\Domain\GroupTree;
use App\Modules\People\Domain\PersonRules;
use App\Modules\People\Infrastructure\Person;
use App\Modules\People\Infrastructure\PersonGroupTable;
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

/** The person groups and the template of new parishes (ADR-0092 item 3). */
#[CoversClass(PersonGroupTable::class)]
#[CoversClass(PersonGroup::class)]
#[CoversClass(TemplateEntry::class)]
#[UsesClass(GroupTree::class)]
#[UsesClass(PersonRules::class)]
#[UsesClass(GroupProblem::class)]
#[UsesClass(ParishPersonGroup::class)]
#[UsesClass(TenantPersonGroup::class)]
final class PersonGroupTableTest extends TestCase
{
    use TenantDatabases;

    private PersonGroups $groups;

    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->groups = $this->app->make(PersonGroups::class);
        $this->actor = AccountFactory::new()->create()->id;
    }

    private function parish(string $name, string $code): int
    {
        $parish = $this->app->make(Parishes::class)->add($name, $code);
        self::assertIsInt($parish);

        return $parish;
    }

    private function group(string $name, ?int $parent = null, ?int $parish = null): int
    {
        $group = $this->groups->add($name, $parent, $parish, $this->actor);
        self::assertIsInt($group);

        return $group;
    }

    /** @return list<array{string, int|null}> the groups by their name or shipped key, with their parish */
    private function shown(?int $parish = -1): array
    {
        return array_values(array_map(
            static fn (PersonGroup $group): array => [$group->name ?? (string) $group->shipped, $group->parish],
            array_filter($this->groups->all(), static fn (PersonGroup $group): bool => $parish === -1 || $group->parish === $parish),
        ));
    }

    /** @return list<string> */
    private function audited(): array
    {
        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records;

        return array_values(array_reverse(array_map(static fn (AuditRecord $record): string => $record->action, array_filter($records, static fn (AuditRecord $record): bool => str_starts_with($record->action, 'person_group') || str_starts_with($record->action, 'people.groups')))));
    }

    #[Requirement('FR-DIR-012')]
    #[Requirement('FR-DIR-011')]
    #[Requirement('FR-ADM-024')]
    public function test_the_shipped_groups_of_the_tenant_and_of_every_parish_are_placed_once(): void
    {
        $martin = $this->parish('St. Martin', 'STM');

        self::assertSame(array_map(static fn (TenantPersonGroup $group): array => [$group->value, null], TenantPersonGroup::cases()), $this->shown(null));
        self::assertSame(array_map(static fn (ParishPersonGroup $group): array => [$group->value, $martin], ParishPersonGroup::cases()), $this->shown($martin));
        self::assertSame(array_map(static fn (ParishPersonGroup $group): string => $group->value, ParishPersonGroup::cases()), array_map(static fn (TemplateEntry $entry): ?string => $entry->shipped, $this->groups->template()));
        // A shipped group the administrator removed does not come back.
        $placeholder = array_values(array_filter($this->groups->all(), static fn (PersonGroup $group): bool => $group->shipped === TenantPersonGroup::Placeholder->value))[0];
        self::assertNull($this->groups->remove($placeholder->id, $this->actor));
        self::assertNotContains([TenantPersonGroup::Placeholder->value, null], $this->shown(null));
        self::assertCount(count(ParishPersonGroup::cases()), $this->shown($martin));
        // Shipping is not a change anybody made.
        self::assertSame(['person_groups.removed'], $this->audited());
    }

    #[Requirement('FR-DIR-011')]
    #[Requirement('FR-ADM-024')]
    public function test_a_new_parish_starts_from_the_template_as_it_stands(): void
    {
        $this->groups->template();
        $entries = $this->groups->template();
        $readers = array_values(array_filter($entries, static fn (TemplateEntry $entry): bool => $entry->shipped === ParishPersonGroup::Readers->value))[0];
        self::assertNull($this->groups->renameInTemplate($readers->id, 'Lektorinnen', $this->actor));
        $this->groups->removeFromTemplate($entries[0]->id, $this->actor);
        $added = $this->groups->addToTemplate(' Jugendarbeit ', $this->actor);
        self::assertIsInt($added);
        $this->groups->moveInTemplate($added, -1, $this->actor);
        $this->groups->moveInTemplate($added, 1, $this->actor);
        $this->groups->moveInTemplate($added, 1, $this->actor);
        self::assertSame(GroupProblem::InvalidName, $this->groups->addToTemplate(' ', $this->actor));
        self::assertSame(GroupProblem::InvalidName, $this->groups->renameInTemplate($added, str_repeat('x', 101), $this->actor));

        $baden = $this->parish('Baden', 'BAD');

        $names = array_map(static fn (array $group): string => $group[0], $this->shown($baden));
        self::assertNotContains(ParishPersonGroup::Sacristan->value, $names);
        self::assertContains('Lektorinnen', $names);
        self::assertSame('Jugendarbeit', $names[count($names) - 1]);
        // A later change of the template changes no group that exists.
        $this->groups->addToTemplate('Besuchsdienst', $this->actor);
        self::assertNotContains('Besuchsdienst', array_map(static fn (array $group): string => $group[0], $this->shown($baden)));
        self::assertSame(
            ['person_group_template.renamed', 'person_group_template.removed', 'person_group_template.added', 'person_group_template.moved', 'person_group_template.moved', 'person_group_template.added'],
            $this->audited(),
        );
        $this->expectException(InvalidArgumentException::class);
        $this->groups->moveInTemplate($added, 2, $this->actor);
    }

    #[Requirement('FR-DIR-009')]
    #[Requirement('FR-DIR-010')]
    public function test_groups_nest_and_show_their_member_and_subgroup_counts(): void
    {
        $choir = $this->group('Chor');
        $sopranos = $this->group('Sopran', $choir);
        $this->group('Alt', $choir);
        $people = PersonFactory::new()->count(3)->create()->pluck('id')->all();
        self::assertNull($this->groups->assign($people[0], [$choir, $sopranos], $this->actor));
        self::assertNull($this->groups->assign($people[1], [$sopranos, $sopranos], $this->actor));
        self::assertNull($this->groups->assign($people[1], [$sopranos], $this->actor));
        self::assertSame(GroupProblem::UnknownGroup, $this->groups->assign($people[2], [999_999], $this->actor));

        $byId = [];
        foreach ($this->groups->all() as $group) {
            $byId[$group->id] = $group;
        }
        self::assertSame([1, 2], [$byId[$choir]->members, $byId[$choir]->children]);
        self::assertSame([2, 0, $choir], [$byId[$sopranos]->members, $byId[$sopranos]->children, $byId[$sopranos]->parent]);
        self::assertSame([$people[0], $people[1]], $this->groups->members($sopranos));
        self::assertSame([$choir, $sopranos], $this->groups->groupsOf($people[0]));
        $order = array_map(static fn (PersonGroup $group): string => (string) ($group->name ?? $group->shipped), $this->groups->all());
        self::assertSame(['Chor', 'Sopran', 'Alt'], array_values(array_intersect($order, ['Chor', 'Sopran', 'Alt'])));
        self::assertSame(['person_groups.added', 'person_groups.added', 'person_groups.added', 'people.groups-changed', 'people.groups-changed'], $this->audited());
    }

    #[Requirement('FR-DIR-009')]
    #[Requirement('FR-DIR-012')]
    public function test_a_group_lies_once_in_one_place_and_never_below_itself(): void
    {
        $martin = $this->parish('St. Martin', 'STM');
        $baden = $this->parish('Baden', 'BAD');
        $choir = $this->group('Chor', null, $martin);
        $sopranos = $this->group('Sopran', $choir);
        $youth = $this->group('Jugend', null, $baden);

        self::assertSame($martin, array_values(array_filter($this->groups->all(), static fn (PersonGroup $group): bool => $group->id === $sopranos))[0]->parish);
        self::assertSame(GroupProblem::OwnAncestor, $this->groups->change($choir, 'Chor', $sopranos, $this->actor));
        self::assertSame(GroupProblem::OtherParish, $this->groups->change($youth, 'Jugend', $choir, $this->actor));
        self::assertSame(GroupProblem::UnknownParent, $this->groups->change($youth, 'Jugend', 999_999, $this->actor));
        self::assertSame(GroupProblem::UnknownParent, $this->groups->add('X', 999_999, null, $this->actor));
        self::assertSame(GroupProblem::UnknownParish, $this->groups->add('X', null, 999_999, $this->actor));
        self::assertSame(GroupProblem::InvalidName, $this->groups->add(str_repeat('x', 101), null, null, $this->actor));
        self::assertSame(GroupProblem::InvalidName, $this->groups->change($youth, '', null, $this->actor));
        self::assertNull($this->groups->change($sopranos, 'Sopran', null, $this->actor));
        self::assertNull($this->groups->change($sopranos, ' Soprane ', null, $this->actor));
        self::assertSame('Soprane', array_values(array_filter($this->groups->all(), static fn (PersonGroup $group): bool => $group->id === $sopranos))[0]->name);
        $this->expectException(InvalidArgumentException::class);
        $this->groups->change(999_999, 'X', null, $this->actor);
    }

    #[Requirement('FR-DIR-009')]
    public function test_a_group_is_reordered_deactivated_and_removed_without_touching_its_members(): void
    {
        $first = $this->group('Erste');
        $second = $this->group('Zweite');
        $child = $this->group('Kind', $second);
        $person = PersonFactory::new()->create()->id;
        $this->groups->assign($person, [$child], $this->actor);

        $this->groups->move($second, -1, $this->actor);
        $this->groups->move($second, -1, $this->actor);
        $names = array_map(static fn (PersonGroup $group): string => (string) ($group->name ?? $group->shipped), $this->groups->all());
        self::assertSame(['Zweite', 'Kind', 'Erste'], array_values(array_intersect($names, ['Erste', 'Zweite', 'Kind'])));
        $this->groups->setActive($first, false, $this->actor);
        $this->groups->setActive($first, false, $this->actor);
        self::assertFalse(array_values(array_filter($this->groups->all(), static fn (PersonGroup $group): bool => $group->id === $first))[0]->active);
        $this->groups->setActive($first, true, $this->actor);
        self::assertSame(GroupProblem::HasChildren, $this->groups->remove($second, $this->actor));
        self::assertNull($this->groups->remove($child, $this->actor));
        self::assertSame([], $this->groups->groupsOf($person));
        self::assertNotNull(Person::query()->find($person));
        self::assertSame(
            ['person_groups.added', 'person_groups.added', 'person_groups.added', 'people.groups-changed', 'person_groups.moved', 'person_groups.moved', 'person_groups.deactivated', 'person_groups.reactivated', 'person_groups.removed'],
            $this->audited(),
        );
        $this->expectException(InvalidArgumentException::class);
        $this->groups->move($first, 2, $this->actor);
    }
}
