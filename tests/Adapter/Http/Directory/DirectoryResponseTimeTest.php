<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Directory;

use App\Adapters\Http\Directory\DirectoryController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\PersonGroup;
use App\Modules\People\Contracts\PersonGroups;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The response time of the directory at the reference scale (NFR-PERF-008, ADR-0092): about 350
 * persons in about 20 person groups, each with contact details, measured from request to the
 * rendered properties of the page, for a reader with and one without the contact-data permission.
 */
#[CoversClass(DirectoryController::class)]
final class DirectoryResponseTimeTest extends TestCase
{
    use TenantDatabases;

    private const int RUNS = 10;

    private const int PEOPLE = 350;

    /** @var list<int> */
    private array $groups = [];

    protected function setUp(): void
    {
        parent::setUp();
        $parishes = $this->app->make(Parishes::class);
        foreach (['St. Martin', 'Baden'] as $index => $name) {
            self::assertIsInt($parishes->add($name, sprintf('P%02d', $index)));
        }
        // The shipped groups of the tenant and of two parishes: 9 and 2 × 8, about 20 in all.
        $this->groups = array_map(static fn (PersonGroup $group): int => $group->id, $this->app->make(PersonGroups::class)->all());
        $now = '2026-12-10 09:00:00';
        $rows = [];
        for ($index = 1; $index <= self::PEOPLE; $index++) {
            $rows[] = [
                'number' => 10_000 + $index, 'first_name' => "Vorname{$index}", 'last_name' => sprintf('Nachname%03d', $index),
                'function_label' => $index % 3 === 0 ? 'Katechetin' : null, 'business_phone' => '056 222 '.sprintf('%02d %02d', intdiv($index, 100), $index % 100),
                'list_internally' => true, 'list_publicly' => false, 'show_on_website' => false, 'archived' => false, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('people')->insert($rows);
        $ids = DB::table('people')->where('number', '>', 10_000)->orderBy('number')->pluck('id')->all();
        $emails = [];
        $members = [];
        foreach ($ids as $position => $id) {
            $emails[] = ['person_id' => $id, 'position' => 1, 'address' => "person{$position}@example.ch"];
            $members[] = ['person_group_id' => $this->groups[$position % count($this->groups)], 'person_id' => $id];
            if ($position % 4 === 0) {
                $members[] = ['person_group_id' => $this->groups[($position + 7) % count($this->groups)], 'person_id' => $id];
            }
        }
        DB::table('person_emails')->insert($emails);
        DB::table('person_group_members')->insert($members);
    }

    private function reader(bool $contact): Authenticatable
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, $contact ? [new Grant(Permission::ViewContactData)] : []);

        return $account;
    }

    /**
     * The 95th percentile of the time a page takes, in seconds, and its properties.
     *
     * @return array{float, array<string, mixed>}
     */
    private function timed(string $uri): array
    {
        $props = [];
        $seconds = [];
        for ($run = 0; $run <= self::RUNS; $run++) {
            $started = hrtime(true);
            $this->get($uri)->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });
            if ($run > 0) {
                $seconds[] = (hrtime(true) - $started) / 1e9;
            }
        }
        sort($seconds);

        /** @var array<string, mixed> $props */
        return [$seconds[(int) ceil(0.95 * count($seconds)) - 1], $props];
    }

    #[Requirement('NFR-PERF-008')]
    public function test_the_alphabetical_and_the_grouped_view_meet_their_target_with_and_without_contact_data(): void
    {
        self::assertGreaterThanOrEqual(19, count($this->groups));
        foreach ([true, false] as $contact) {
            $this->actingAs($this->reader($contact));

            [$seconds, $props] = $this->timed(route('people.index', ['size' => '200']));
            self::assertIsArray($props['people']);
            self::assertSame(DB::table('people')->count(), $props['people']['total']);
            self::assertCount(200, $props['people']['rows']);
            self::assertSame($contact, in_array('phones', (array) $props['columns'], true));
            self::assertLessThan(1.5, $seconds, 'The 95th percentile of the alphabetical view.');

            [$seconds, $props] = $this->timed(route('people.index', ['view' => 'grouped', 'open' => implode(',', $this->groups)]));
            $shown = array_sum(array_map(static fn (array $group): int => count($group['people'] ?? []), (array) $props['groups']));
            self::assertGreaterThanOrEqual(self::PEOPLE, $shown);
            self::assertLessThan(1.5, $seconds, 'The 95th percentile of the grouped view with every group open.');
        }
    }
}
