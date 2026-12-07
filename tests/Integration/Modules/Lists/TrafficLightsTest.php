<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Lists\Application\TrafficLightKeeping;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Lists\Contracts\TrafficLight;
use App\Modules\Lists\Contracts\TrafficLightColour;
use App\Modules\Lists\Contracts\TrafficLightFault;
use App\Modules\Lists\Contracts\TrafficLightProblem;
use App\Modules\Lists\Contracts\TrafficLights;
use App\Modules\Lists\Infrastructure\SavedListTable;
use App\Modules\Scheduling\Contracts\BookingKind;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The traffic lights of the accounts on the saved lists (ADR-0083). */
#[CoversClass(TrafficLightKeeping::class)]
#[CoversClass(SavedListTable::class)]
final class TrafficLightsTest extends TestCase
{
    use TenantDatabases;

    private const array DEFAULTS = [['from' => 0, 'colour' => 'green', 'label' => 'None'], ['from' => 1, 'colour' => 'amber', 'label' => 'Few'], ['from' => 4, 'colour' => 'red', 'label' => 'Many']];

    private SavedLists $lists;

    private TrafficLights $lights;

    private ListReader $anna;

    private ListReader $ben;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lists = $this->app->make(SavedLists::class);
        $this->lights = $this->app->make(TrafficLights::class);
        [$this->anna, $this->ben] = [$this->reader(), $this->reader()];
    }

    private function reader(): ListReader
    {
        $account = AccountFactory::new()->create();

        return new ListReader($account->id, $account->person_id, false);
    }

    private function added(ListReader $reader, string $name, ListVisibility $visibility = ListVisibility::AllUsers): int
    {
        $id = $this->lists->add($reader, new ListDetails($name, null, null, $visibility, new ListDefinition([BookingKind::Event], [new ListCriterion('title', Operator::Contains, ['Advent'])])));
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @param  ?list<TrafficLightProblem>  $problems
     * @return ?list<array{string, list<int>, ?int}>
     */
    private static function faults(?array $problems): ?array
    {
        return $problems === null ? null : array_map(static fn (TrafficLightProblem $problem): array => [$problem->fault->value, $problem->conditions, $problem->until], $problems);
    }

    /** @return list<array{int, string, string}> */
    private static function conditions(?TrafficLight $light): array
    {
        return array_map(static fn ($condition): array => [$condition->from, $condition->colour->value, $condition->label], $light->conditions ?? []);
    }

    #[Requirement('FR-LST-066')]
    #[Requirement('FR-LST-067')]
    #[Requirement('FR-LST-074')]
    #[Requirement('FR-LST-038')]
    public function test_each_account_keeps_a_light_of_its_own_on_a_list_it_may_see(): void
    {
        $list = $this->added($this->anna, 'Advent');
        self::assertNull($this->lights->of($this->anna, $list));
        self::assertSame([], $this->lights->all($this->anna));

        // Entered in any order, kept from the lowest boundary; five conditions come back unchanged.
        $five = [['from' => '9', 'colour' => 'hidden', 'label' => ' Viel '], ...self::DEFAULTS, ['from' => 20, 'colour' => 'red', 'label' => 'Zu viel']];
        self::assertNull($this->lights->keep($this->anna, $list, $five, true));
        self::assertNull($this->lights->keep($this->ben, $list, [['from' => 0, 'colour' => 'red', 'label' => 'Alle']], false));

        $annas = $this->lights->of($this->anna, $list);
        self::assertSame([[0, 'green', 'None'], [1, 'amber', 'Few'], [4, 'red', 'Many'], [9, 'hidden', 'Viel'], [20, 'red', 'Zu viel']], self::conditions($annas));
        self::assertTrue($annas?->hideAtZero);
        self::assertSame($list, $annas->list);
        self::assertSame(TrafficLightColour::Hidden, $annas->conditions[3]->colour);
        $bens = $this->lights->of($this->ben, $list);
        self::assertSame([[0, 'red', 'Alle']], self::conditions($bens));
        self::assertFalse($bens?->hideAtZero);

        // Saving again replaces the light; removing it is the account's own.
        self::assertNull($this->lights->keep($this->anna, $list, self::DEFAULTS, false));
        self::assertCount(3, $this->lights->of($this->anna, $list)->conditions ?? []);
        self::assertFalse($this->lights->of($this->anna, $list)?->hideAtZero);
        $this->lights->remove($this->anna, $list);
        self::assertNull($this->lights->of($this->anna, $list));
        self::assertNotNull($this->lights->of($this->ben, $list));
    }

    #[Requirement('FR-LST-067')]
    #[Requirement('FR-LST-069')]
    #[Requirement('FR-LST-075')]
    public function test_a_light_that_does_not_hold_is_refused_with_what_is_wrong_and_changes_nothing(): void
    {
        $list = $this->added($this->anna, 'Advent');
        self::assertNull($this->lights->keep($this->anna, $list, self::DEFAULTS, false));

        self::assertSame([['too_many_conditions', [], null]], self::faults($this->lights->keep($this->anna, $list, [...self::DEFAULTS, ['from' => 5, 'colour' => 'red', 'label' => 'a'], ['from' => 6, 'colour' => 'red', 'label' => 'b'], ['from' => 7, 'colour' => 'red', 'label' => 'c']], false)));
        self::assertSame([['label', [1], null]], self::faults($this->lights->keep($this->anna, $list, [['from' => 0, 'colour' => 'green', 'label' => 'a'], ['from' => 1, 'colour' => 'red', 'label' => '  ']], false)));
        self::assertSame([['same_boundary', [0, 1], null], ['uncovered', [], 1]], self::faults($this->lights->keep($this->anna, $list, [['from' => 2, 'colour' => 'green', 'label' => 'a'], ['from' => 2, 'colour' => 'red', 'label' => 'b']], false)));
        self::assertSame([['colour', [0], null]], self::faults($this->lights->keep($this->anna, $list, [['from' => 0, 'colour' => 'blue', 'label' => 'a']], false)));
        self::assertSame([['boundary', [0], null], ['uncovered', [], 999_999]], self::faults($this->lights->keep($this->anna, $list, [['from' => 1_000_000, 'colour' => 'red', 'label' => 'a']], false)));
        self::assertSame([['label', [0], null]], self::faults($this->lights->keep($this->anna, $list, [['from' => 0, 'colour' => 'red', 'label' => str_repeat('a', 41)]], false)));
        self::assertSame([['no_condition', [], null]], self::faults($this->lights->keep($this->anna, $list, [], false)));
        self::assertSame([['no_condition', [], null]], self::faults($this->lights->keep($this->anna, $list, ['red'], false)));
        self::assertCount(3, $this->lights->of($this->anna, $list)->conditions ?? []);
    }

    #[Requirement('FR-LST-066')]
    #[Requirement('FR-LST-072')]
    public function test_a_light_stays_with_its_account_when_the_list_is_no_longer_seen_and_goes_with_the_list(): void
    {
        $private = $this->added($this->anna, 'Nur meine', ListVisibility::Private);
        $open = $this->added($this->anna, 'Advent');
        // A list the account may not see takes no light.
        self::assertSame([], $this->lights->keep($this->ben, $private, self::DEFAULTS, false));
        self::assertNull($this->lights->of($this->ben, $private));
        self::assertNull($this->lights->keep($this->ben, $open, self::DEFAULTS, true));
        self::assertNull($this->lights->keep($this->anna, $private, self::DEFAULTS, false));
        self::assertNull($this->lights->keep($this->anna, $open, self::DEFAULTS, false));
        self::assertSame([$private, $open], array_map(static fn (TrafficLight $light): int => $light->list, $this->lights->all($this->anna)));

        // The list becomes private: the light stays, is answered and can be removed.
        self::assertNull($this->lists->change($this->anna, $open, new ListDetails('Advent', null, null, ListVisibility::Private, new ListDefinition([BookingKind::Event]))));
        self::assertNotNull($this->lights->of($this->ben, $open));
        self::assertSame([], $this->lights->keep($this->ben, $open, self::DEFAULTS, false));
        self::assertTrue($this->lights->of($this->ben, $open)?->hideAtZero, 'A refused change leaves the light as it was.');
        $this->lights->remove($this->ben, $open);
        self::assertSame([], $this->lights->all($this->ben));

        // Deleting a list deletes its lights; an account that is gone leaves none.
        self::assertNull($this->lists->delete($this->anna, $private));
        self::assertSame([$open], array_map(static fn (TrafficLight $light): int => $light->list, $this->lights->all($this->anna)));
        $visible = $this->added($this->anna, 'Vesper');
        self::assertNull($this->lights->keep($this->ben, $visible, self::DEFAULTS, false));
        $accounts = $this->app->make(Accounts::class);
        $accounts->deactivate($this->ben->account);
        $accounts->delete($this->ben->account);
        $this->lists->visible($this->anna);
        self::assertSame([$this->anna->account], DB::table('list_traffic_lights')->pluck('account_id')->all());
    }

    public function test_an_account_keeps_at_most_twenty_lights(): void
    {
        $lists = array_map(fn (int $number): int => $this->added($this->anna, "Liste {$number}"), range(1, 21));
        foreach (array_slice($lists, 0, 20) as $list) {
            self::assertNull($this->lights->keep($this->anna, $list, self::DEFAULTS, false));
        }

        self::assertSame([['too_many_lights', [], null]], self::faults($this->lights->keep($this->anna, $lists[20], self::DEFAULTS, false)));
        self::assertSame(TrafficLightFault::TooManyLights, $this->lights->keep($this->anna, $lists[20], self::DEFAULTS, false)[0]->fault ?? null);
        // Changing one of the twenty is not one more.
        self::assertNull($this->lights->keep($this->anna, $lists[0], [['from' => 0, 'colour' => 'red', 'label' => 'x']], false));
        self::assertNull($this->lights->keep($this->ben, $lists[20], self::DEFAULTS, false));
        // A light stored with something that is no condition is not answered.
        DB::table('list_traffic_lights')->where('account_id', $this->ben->account)->update(['conditions' => '[{"from":0,"colour":"blue","label":"x"}]']);
        self::assertSame([], $this->lights->all($this->ben));
        DB::table('list_traffic_lights')->where('account_id', $this->ben->account)->update(['conditions' => '"x"']);
        self::assertSame([], $this->lights->all($this->ben));
    }
}
