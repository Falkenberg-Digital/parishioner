<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Accounts\Contracts\TokenState;
use App\Modules\Lists\Application\FeedKeeping;
use App\Modules\Lists\Contracts\CalendarFeeds;
use App\Modules\Lists\Contracts\FeedAccess;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Which feeds an account holds and which bookings a feed reads (ADR-0102 items 3 to 6). It is 10 March 2027, 08:00 UTC. */
#[CoversClass(FeedKeeping::class)]
#[CoversClass(FeedAccess::class)]
final class CalendarFeedsTest extends TestCase
{
    use TenantDatabases;

    private CalendarFeeds $feeds;

    private ListReader $anna;

    private ListReader $ada;

    private int $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-03-10 08:00:00 UTC')));
        $this->feeds = $this->app->make(CalendarFeeds::class);
        $anna = AccountFactory::new()->create();
        $ada = AccountFactory::new()->create();
        $this->app->make(Permissions::class)->replace($ada->id, [new Grant(Permission::AdministerTenant)]);
        $this->anna = new ListReader($anna->id, $anna->person_id, false);
        $this->ada = new ListReader($ada->id, $ada->person_id, true);
        $list = $this->app->make(SavedLists::class)->add($this->ada, new ListDetails('Anlässe', null, null, ListVisibility::AllUsers, new ListDefinition([BookingKind::Event])));
        self::assertIsInt($list);
        $this->list = $list;
    }

    /** Inserts events that start at the given instants and last an hour; returns their ids. */
    private function events(string ...$starts): array
    {
        $ids = [];
        foreach ($starts as $start) {
            $at = new DateTimeImmutable($start.' UTC');
            $ids[] = (int) DB::table('bookings')->insertGetId([
                'kind' => 'event', 'title' => 'Anlass', 'status' => 'planned',
                'starts_at' => $at->format('Y-m-d H:i:s'), 'ends_at' => $at->add(new DateInterval('PT1H'))->format('Y-m-d H:i:s'),
                'created_by' => 999, 'created_at' => '2027-01-01 08:00:00', 'last_changed_by' => 999, 'last_changed_at' => '2027-01-01 08:00:00',
            ]);
        }

        return $ids;
    }

    #[Requirement('INT-CAL-013')]
    #[Requirement('FR-USR-021')]
    #[Requirement('INT-CAL-014')]
    public function test_an_account_subscribes_to_a_list_it_reads_and_ends_only_its_own_feeds(): void
    {
        self::assertNull($this->feeds->subscribe($this->anna, 999_999, FeedFormat::Standard, ''));
        $issued = $this->feeds->subscribe($this->anna, $this->list, FeedFormat::PublicShort, '');
        self::assertNotNull($issued);
        self::assertSame((new DateTimeImmutable('2028-03-10 08:00:00 UTC'))->getTimestamp(), $issued->expiresAt, 'A feed address lasts twelve months.');
        $other = $this->feeds->subscribe($this->ada, $this->list, FeedFormat::Internal, 'Ada');
        self::assertNotNull($other);

        $mine = $this->feeds->feeds($this->anna);
        self::assertCount(1, $mine);
        self::assertSame([$issued->id, $this->list, 'list '.$this->list, FeedFormat::PublicShort, 0, TokenState::Active], [$mine[0]->token, $mine[0]->list, $mine[0]->label, $mine[0]->format, $mine[0]->uses, $mine[0]->state]);
        self::assertSame([], $this->feeds->feeds($this->anna, $this->list + 1));
        self::assertFalse($this->feeds->end($this->anna, $other->id));

        $access = $this->feeds->open($issued->value);
        self::assertEquals(new FeedAccess($issued->id, $this->anna->account, $this->list, FeedFormat::PublicShort, 'list:'.$this->list.':ical_public_short'), $access);
        self::assertNull($this->feeds->open('pt_unknown'));
        self::assertSame(1, $this->feeds->feeds($this->anna)[0]->uses);

        self::assertTrue($this->feeds->end($this->anna, $issued->id));
        self::assertSame([], $this->feeds->feeds($this->anna));
        self::assertNull($this->feeds->open($issued->value));
    }

    #[Requirement('INT-CAL-013')]
    public function test_a_token_of_another_kind_opens_no_feed_and_an_archived_list_takes_no_subscription(): void
    {
        $tokens = $this->app->make(AccessTokens::class);
        $foreign = $tokens->issue($this->anna->account, TokenKind::Machine, 'list:'.$this->list.':ical_standard', 'x');
        self::assertNull($this->feeds->open($foreign->value));
        self::assertSame([], $this->feeds->feeds($this->anna));

        self::assertNull($this->app->make(SavedLists::class)->setArchived($this->ada, $this->list, true));
        self::assertNull($this->feeds->subscribe($this->anna, $this->list, FeedFormat::Standard, ''));
    }

    #[Requirement('INT-CAL-011')]
    #[Requirement('INT-CAL-019')]
    public function test_a_feed_reads_from_a_month_back_and_a_deleted_list_ends_it(): void
    {
        [$old, $recent, $future] = $this->events('2027-02-01 10:00', '2027-02-10 10:00', '2027-04-01 10:00');
        $issued = $this->feeds->subscribe($this->anna, $this->list, FeedFormat::Standard, 'Anna');
        self::assertNotNull($issued);
        $access = $this->feeds->open($issued->value);
        self::assertNotNull($access);

        $selection = $this->feeds->select($access);
        self::assertSame(['Anlässe', FeedFormat::Standard, $this->anna->account], [$selection->name, $selection->format, $selection->account]);
        self::assertEqualsCanonicalizing([$recent, $future], $selection->bookings);
        self::assertNotContains($old, $selection->bookings);

        self::assertNull($this->app->make(SavedLists::class)->setArchived($this->ada, $this->list, true));
        self::assertSame([null, []], [$this->feeds->select($access)->name, $this->feeds->select($access)->bookings]);
        self::assertNotNull($this->feeds->open($issued->value), 'An archived list keeps its feeds.');

        self::assertNull($this->app->make(SavedLists::class)->delete($this->ada, $this->list));
        self::assertSame([], $this->feeds->select($access)->bookings);
        self::assertNull($this->feeds->open($issued->value), 'A deleted list ends its feeds.');
    }

    #[Requirement('INT-CAL-013')]
    public function test_a_feed_of_a_deleted_account_is_empty(): void
    {
        $this->events('2027-03-20 10:00');
        $access = new FeedAccess(1, 999_999, $this->list, FeedFormat::Standard, 'list:'.$this->list.':ical_standard');

        self::assertSame([null, []], [$this->feeds->select($access)->name, $this->feeds->select($access)->bookings]);
    }
}
