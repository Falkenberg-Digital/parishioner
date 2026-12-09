<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Calendar;

use App\Adapters\Http\Calendar\CalendarExportsController;
use App\Adapters\Http\TableFiles;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\PdfText;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Files of the calendar (ADR-0103 item 10): the bookings of the period a view shows, and the year
 * overview as a PDF with the holidays.
 */
#[CoversClass(CalendarExportsController::class)]
#[CoversClass(TableFiles::class)]
final class CalendarExportsTest extends TestCase
{
    use PdfText;
    use TenantDatabases;

    private int $martin;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        // It is Thursday, 10 December 2026.
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $reader = AccountFactory::new()->withTwoFactor()->create();
        $id = $reader->getAuthIdentifier();
        self::assertIsInt($id);
        $this->account = $id;
        $this->app->make(Permissions::class)->replace($id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $this->actingAs($reader);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $event = ['kind' => 'event', 'organizer' => $anna, 'status' => 'planned', 'parishes' => [$martin]];
        foreach ([
            [...$event, 'title' => 'Rorate', 'start' => '2026-12-08T06:30', 'end' => '2026-12-08T07:30'],
            [...$event, 'title' => 'Lager', 'start' => '2026-11-28T15:00', 'end' => '2026-12-02T11:00'],
            [...$event, 'title' => 'Neujahr', 'start' => '2027-01-01T10:00', 'end' => '2027-01-01T11:00'],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
        $days = $this->app->make(CalendarDays::class);
        $days->add(CalendarDayKind::PublicHoliday, '2026-12-08', '2026-12-08', 'Mariä Empfängnis', null, null, 1);
        $days->add(CalendarDayKind::SchoolHoliday, '2026-12-19', '2027-01-03', 'Weihnachtsferien', null, $this->martin, 1);
    }

    /** @return list<AuditRecord> */
    private function exports(): array
    {
        return $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'exports.created'), 1, 10)->records;
    }

    private static function content(BinaryFileResponse $response): string
    {
        return (string) file_get_contents($response->getFile()->getPathname());
    }

    #[Requirement('FR-CAL-062')]
    #[Requirement('INT-EXP-011')]
    public function test_the_period_of_a_view_is_exported_with_what_it_was_made_from(): void
    {
        $response = $this->get(route('calendar.file', ['view' => 'week', 'format' => 'csv', 'date' => '2026-12-08', 'list' => 'all']));

        $response->assertOk();
        self::assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        self::assertStringContainsString('attachment; filename=', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('_2026-12-07-2026-12-13_20261210-1000.csv', (string) $response->headers->get('Content-Disposition'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $lines = explode("\r\n", trim(self::content($response->baseResponse)));
        self::assertStringContainsString('2026-12-07 to 2026-12-13', $lines[0]);
        self::assertStringContainsString('all parishes', $lines[0]);
        self::assertSame('Cancelled bookings are left out.', $lines[1]);
        self::assertSame('Start,End,Title,Booking kind,Status,Rooms', $lines[2]);
        self::assertCount(4, $lines, 'Rorate only: the camp ended the week before.');
        self::assertStringContainsString('Rorate,Event,', $lines[3]);
        self::assertSame([['calendar', 'csv', 1]], array_map(static fn (AuditRecord $record): array => [$record->subjectType, $record->after['format'] ?? null, $record->after['rows'] ?? null], $this->exports()));

        $month = $this->get(route('calendar.file', ['view' => 'month', 'format' => 'pdf', 'date' => '2026-12-08', 'list' => 'all']));
        $month->assertOk();
        self::assertInstanceOf(BinaryFileResponse::class, $month->baseResponse);
        $text = implode("\n", array_merge(...self::pdfPages(self::content($month->baseResponse))));
        self::assertStringContainsString('Rorate', $text);
        self::assertStringContainsString('Lager', $text);
        self::assertStringNotContainsString('Neujahr', $text);
    }

    #[Requirement('FR-CAL-062')]
    public function test_a_period_without_bookings_is_not_exported_and_a_wrong_format_is_refused(): void
    {
        $this->get(route('calendar.file', ['view' => 'day', 'format' => 'xlsx', 'date' => '2026-12-09']))
            ->assertRedirect(route('calendar.day', ['date' => '2026-12-09']))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'The period shows no bookings, so there is nothing to export.']);
        $this->get(route('calendar.file', ['view' => 'week', 'format' => 'docx']))->assertSessionHasErrors('format');
        $this->get(route('calendar.file', ['view' => 'decade', 'format' => 'csv']))->assertSessionHasErrors('view');
        self::assertSame([], $this->exports());
    }

    #[Requirement('INT-EXP-016')]
    public function test_the_year_overview_names_bookings_and_holidays_and_counts_in_heat_mode(): void
    {
        $response = $this->get(route('calendar.overview', ['date' => '2026-06-01', 'list' => 'all']));

        $response->assertOk();
        self::assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        $lines = array_merge(...self::pdfPages(self::content($response->baseResponse)));
        self::assertContains('December', $lines);
        self::assertContains('Rorate', $lines);
        self::assertContains('Mariä Empfängnis', $lines);
        self::assertContains('Weihnachtsferien', $lines);
        self::assertCount(5, array_keys($lines, 'Lager', true), 'The camp on each of its days, 28 November to 2 December.');
        self::assertNotContains('Neujahr', $lines, 'The next year is another file.');

        $heat = $this->get(route('calendar.overview', ['date' => '2026-06-01', 'list' => 'all', 'mode' => 'heat']));
        self::assertInstanceOf(BinaryFileResponse::class, $heat->baseResponse);
        $counts = array_merge(...self::pdfPages(self::content($heat->baseResponse)));
        self::assertNotContains('Rorate', $counts);
        self::assertContains('1', $counts);
        self::assertCount(2, $this->exports());
    }

    #[Requirement('FR-CAL-062')]
    #[Requirement('INT-EXP-025')]
    public function test_what_the_address_leaves_open_comes_from_the_default_export_profile(): void
    {
        // Without a profile: a PDF on A4.
        $plain = $this->get(route('calendar.file', ['view' => 'week', 'date' => '2026-12-08', 'list' => 'all']));
        self::assertSame('application/pdf', $plain->headers->get('Content-Type'));
        self::assertInstanceOf(BinaryFileResponse::class, $plain->baseResponse);
        self::assertStringContainsString('/MediaBox [0 0 595.28 841.89]', self::content($plain->baseResponse));

        $this->app->make(ExportProfiles::class)->add($this->account, 'Querformat', FeedFormat::Standard, true, ['format' => 'pdf', 'paper' => 'a5', 'landscape' => true]);
        $week = $this->get(route('calendar.file', ['view' => 'week', 'date' => '2026-12-08', 'list' => 'all']));
        self::assertInstanceOf(BinaryFileResponse::class, $week->baseResponse);
        self::assertStringContainsString('/MediaBox [0 0 595.28 419.53]', self::content($week->baseResponse), 'A5 across, as the profile says.');
        $asked = $this->get(route('calendar.file', ['view' => 'week', 'date' => '2026-12-08', 'list' => 'all', 'paper' => 'letter', 'landscape' => '0']));
        self::assertInstanceOf(BinaryFileResponse::class, $asked->baseResponse);
        self::assertStringContainsString('/MediaBox [0 0 612 792]', self::content($asked->baseResponse), 'What the address says comes first.');
        $year = $this->get(route('calendar.overview', ['date' => '2026-06-01', 'list' => 'all']));
        self::assertInstanceOf(BinaryFileResponse::class, $year->baseResponse);
        self::assertStringContainsString('/MediaBox [0 0 595.28 419.53]', self::content($year->baseResponse), 'The year on the profile\'s paper, always across.');

        $this->app->make(ExportProfiles::class)->add($this->account, 'Tabelle', FeedFormat::Standard, true, ['format' => 'csv_spreadsheet']);
        $csv = $this->get(route('calendar.file', ['view' => 'week', 'date' => '2026-12-08', 'list' => 'all']));
        self::assertSame('text/csv; charset=utf-16le; header=present', $csv->headers->get('Content-Type'));
    }
}
