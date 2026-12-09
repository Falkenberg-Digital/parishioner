<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Contracts\ExportProfile;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Infrastructure\ExportProfileTable;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** An account's export profiles: unique names, at most one default, and the format a feed takes (ADR-0102 item 1). */
#[CoversClass(ExportProfileTable::class)]
#[CoversClass(ExportProfile::class)]
final class ExportProfileTableTest extends TestCase
{
    use TenantDatabases;

    private ExportProfiles $profiles;

    private int $anna;

    private int $ben;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-03-10 08:00:00 UTC')));
        $this->profiles = $this->app->make(ExportProfiles::class);
        $this->anna = AccountFactory::new()->create()->id;
        $this->ben = AccountFactory::new()->create()->id;
    }

    #[Requirement('FR-USR-018')]
    #[Requirement('FR-USR-019')]
    public function test_profiles_have_unique_names_per_account_and_one_default(): void
    {
        self::assertSame(FeedFormat::Standard, $this->profiles->feedFormat($this->anna));
        $plan = $this->profiles->add($this->anna, 'Saalplan', FeedFormat::OccupancyPlan, true);
        $outlook = $this->profiles->add($this->anna, 'Outlook', FeedFormat::OutlookCompatible, false);
        self::assertIsInt($plan);
        self::assertIsInt($outlook);
        self::assertNull($this->profiles->add($this->anna, 'Saalplan', FeedFormat::Standard, false));
        self::assertIsInt($this->profiles->add($this->ben, 'Saalplan', FeedFormat::Internal, false), 'Names are unique per account.');

        self::assertEquals([new ExportProfile($outlook, 'Outlook', FeedFormat::OutlookCompatible, false), new ExportProfile($plan, 'Saalplan', FeedFormat::OccupancyPlan, true)], $this->profiles->of($this->anna));
        self::assertSame(FeedFormat::OccupancyPlan, $this->profiles->feedFormat($this->anna));
        self::assertSame(FeedFormat::OutlookCompatible, $this->profiles->feedFormat($this->anna, $outlook));
        self::assertSame(FeedFormat::OccupancyPlan, $this->profiles->feedFormat($this->anna, 999_999));
        self::assertSame(FeedFormat::Standard, $this->profiles->feedFormat($this->ben));

        self::assertTrue($this->profiles->change($this->anna, $outlook, 'Outlook', FeedFormat::OutlookCompatible, true));
        self::assertSame([false, true], [$this->profiles->find($this->anna, $plan)?->isDefault, $this->profiles->find($this->anna, $outlook)?->isDefault]);
        self::assertSame(1, DB::table('export_profiles')->where('account_id', $this->anna)->where('is_default', true)->count());
        self::assertFalse($this->profiles->change($this->anna, $outlook, 'Saalplan', FeedFormat::Standard, false));
        self::assertFalse($this->profiles->change($this->ben, $outlook, 'Fremd', FeedFormat::Standard, false));
        self::assertNull($this->profiles->find($this->ben, $outlook));
    }

    #[Requirement('FR-USR-018')]
    public function test_only_the_owner_deletes_a_profile_and_an_unknown_stored_format_reads_as_the_standard(): void
    {
        $plan = $this->profiles->add($this->anna, 'Saalplan', FeedFormat::OccupancyPlan, true);
        self::assertIsInt($plan);
        self::assertFalse($this->profiles->delete($this->ben, $plan));
        DB::table('export_profiles')->where('id', $plan)->update(['feed_format' => 'retired']);
        self::assertSame(FeedFormat::Standard, $this->profiles->find($this->anna, $plan)?->feedFormat);
        self::assertSame(FeedFormat::Standard, $this->profiles->feedFormat($this->anna));

        self::assertTrue($this->profiles->delete($this->anna, $plan));
        self::assertFalse($this->profiles->delete($this->anna, $plan));
        self::assertSame([], $this->profiles->of($this->anna));
    }

    #[Requirement('INT-EXP-025')]
    public function test_a_profile_keeps_the_file_options_it_is_given_and_reads_odd_ones_as_none(): void
    {
        $file = ['format' => 'xlsx', 'rows' => 50, 'landscape' => true, 'remark' => null];
        $table = $this->profiles->add($this->anna, 'Tabelle', FeedFormat::Standard, true, $file);
        self::assertIsInt($table);

        self::assertSame($file, $this->profiles->default($this->anna)?->file);
        self::assertNull($this->profiles->default($this->ben));
        self::assertTrue($this->profiles->change($this->anna, $table, 'Tabelle', FeedFormat::Standard, true, ['format' => 'pdf']));
        self::assertSame(['format' => 'pdf'], $this->profiles->find($this->anna, $table)?->file);

        DB::table('export_profiles')->where('id', $table)->update(['options' => '{"format":"csv","rows":2.0,"nested":{"a":1},"7":true}']);
        self::assertSame(['format' => 'csv', 'rows' => 2], $this->profiles->find($this->anna, $table)?->file, 'Only named values are read.');
        DB::table('export_profiles')->where('id', $table)->update(['options' => '[1, 2]']);
        self::assertSame([], $this->profiles->find($this->anna, $table)?->file);
        DB::table('export_profiles')->where('id', $table)->update(['options' => null]);
        self::assertSame([], $this->profiles->find($this->anna, $table)?->file);
    }
}
