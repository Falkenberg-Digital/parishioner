<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\Administration\ExportSettingsController;
use App\Adapters\Http\Lists\ExportRequest;
use App\Adapters\Http\Lists\ListExport;
use App\Adapters\Http\Lists\ListExportsController;
use App\Adapters\Http\Lists\ListExportWriter;
use App\Adapters\Http\Lists\ProduceListExport;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Export\ExportSettings;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\PdfText;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;
use ZipArchive;

/**
 * File exports of a saved list (ADR-0103): the form, the file at once up to 2,000 rows, the refusals,
 * the request in the background above, the account's exports and the tenant's rules. It is
 * 10 December 2026.
 */
#[CoversClass(ListExportsController::class)]
#[CoversClass(ExportRequest::class)]
#[CoversClass(ListExport::class)]
#[CoversClass(ListExportWriter::class)]
#[CoversClass(ProduceListExport::class)]
#[CoversClass(ExportSettingsController::class)]
final class ListExportTest extends TestCase
{
    use PdfText;
    use TenantDatabases;

    private Authenticatable $reader;

    private int $account;

    private int $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $reader = AccountFactory::new()->withTwoFactor()->create();
        $this->reader = $reader;
        $this->account = $reader->id;
        $this->app->make(Permissions::class)->replace($reader->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $this->actingAs($reader);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($saal);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        DB::table('people')->where('id', $anna)->update(['abbreviation' => 'AMU']);
        $event = ['kind' => 'event', 'organizer' => $anna, 'status' => 'planned', 'parishes' => [$parish]];
        foreach ([
            [...$event, 'title' => 'Adventskonzert', 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:30', 'rooms' => [$saal], 'internal_remarks' => 'Schlüssel beim Sakristan'],
            [...$event, 'title' => '=Vesper', 'start' => '2026-12-21T17:00', 'end' => '2026-12-21T18:00'],
            [...$event, 'title' => 'Neujahrsapéro', 'start' => '2027-01-01T11:00', 'end' => '2027-01-01T12:00'],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
        $response = $this->post(route('lists.store'), ['name' => 'Anlässe', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => []])->assertSessionHasNoErrors();
        $this->list = (int) basename((string) $response->headers->get('Location'));
    }

    protected function tearDown(): void
    {
        $this->app->make(Factory::class)->disk('local')->deleteDirectory('exports');
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $form */
    private function export(array $form, ?int $list = null): TestResponse
    {
        return $this->post(route('lists.export.store', ['list' => $list ?? $this->list]), $form);
    }

    /**
     * A list of the events that shows the given columns.
     *
     * @param  list<string>  $attributes
     */
    private function listOf(array $attributes): int
    {
        $columns = array_map(static fn (string $attribute): array => ['a' => $attribute], $attributes);
        $response = $this->post(route('lists.store'), ['name' => 'Advent', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [], 'columns' => $columns])->assertSessionHasNoErrors();

        return (int) basename((string) $response->headers->get('Location'));
    }

    /** The first sheet of a workbook. */
    private static function sheet(string $workbook): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $workbook);
        $zip = new ZipArchive;
        self::assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        return $sheet;
    }

    /** @return array{string, string, string} the file's name, its type and its content */
    private static function file(TestResponse $response): array
    {
        $response->assertOk();
        $answer = $response->baseResponse;
        self::assertInstanceOf(BinaryFileResponse::class, $answer);
        self::assertSame('no-store, private', $answer->headers->get('Cache-Control'));
        self::assertSame(1, preg_match('/^attachment; filename=(\S+)$/', (string) $answer->headers->get('Content-Disposition'), $name));

        return [$name[1], (string) $answer->headers->get('Content-Type'), (string) file_get_contents($answer->getFile()->getPathname())];
    }

    /** Adds bookings straight to the table, enough to pass the limit of an export at once. */
    private function many(int $count): void
    {
        $rows = [];
        for ($index = 0; $index < $count; $index++) {
            $start = 1798012800 + 3600 * $index;
            $rows[] = ['kind' => 'event', 'title' => 'Probe '.$index, 'starts_at' => gmdate('Y-m-d H:i:s', $start), 'ends_at' => gmdate('Y-m-d H:i:s', $start + 1800), 'status' => 'planned',
                'created_by' => $this->account, 'created_at' => '2026-12-01 08:00:00', 'last_changed_by' => $this->account, 'last_changed_at' => '2026-12-01 08:00:00'];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('bookings')->insert($chunk);
        }
    }

    #[Requirement('FR-LST-061')]
    #[Requirement('INT-EXP-001')]
    public function test_the_form_offers_the_formats_and_the_tenants_limits_for_a_list_the_account_reads(): void
    {
        $this->get(route('lists.export.create', ['list' => $this->list, 'sort' => '-title']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('lists/Export')
            ->where('list.name', 'Anlässe')
            ->where('view.sort', '-title')
            ->where('formats', ['pdf', 'csv', 'csv_spreadsheet', 'xlsx'])
            ->where('limits.cap', 20_000)
            ->where('limits.atOnce', 2000)
            ->where('limits.days', 7)
            ->where('profiles', []));

        // The profiles with file options fill the form; one without them is not offered (INT-EXP-025).
        $profiles = $this->app->make(ExportProfiles::class);
        $file = ['format' => 'xlsx', 'columns' => 'all', 'containment' => 'rows', 'rows' => 50, 'paper' => 'a4', 'landscape' => false, 'long_names' => false, 'buildings' => false, 'end_columns' => true];
        $table = $profiles->add($this->account, 'Tabelle', FeedFormat::Standard, true, $file);
        $profiles->add($this->account, 'Nur Feed', FeedFormat::Internal, false);
        $this->get(route('lists.export.create', ['list' => $this->list]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('profiles', [['id' => $table, 'name' => 'Tabelle', 'isDefault' => true, 'file' => $file]]));

        $this->get(route('lists.export.create', ['list' => $this->list + 100]))->assertNotFound();
        $this->post(route('lists.export.store', ['list' => $this->list + 100]), ['format' => 'csv'])->assertNotFound();
    }

    #[Requirement('INT-EXP-011')]
    #[Requirement('INT-EXP-013')]
    #[Requirement('INT-EXP-022')]
    #[Requirement('INT-EXP-026')]
    public function test_a_small_list_is_answered_at_once_as_a_csv_and_the_export_is_recorded(): void
    {
        [$name, $type, $content] = self::file($this->export(['format' => 'csv']));

        self::assertMatchesRegularExpression('/^Anlasse_[A-Za-z-]+_20261210-1000\.csv$/', $name);
        self::assertSame('text/csv; charset=utf-8; header=present', $type);
        self::assertStringContainsString('Adventskonzert', $content);
        self::assertStringContainsString("'=Vesper", $content, 'A value that a spreadsheet would run stays text.');
        self::assertStringContainsString('Neujahrsapéro', $content);

        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'exports.created'), 1, 10)->records;
        self::assertCount(1, $records);
        self::assertSame(['list', (string) $this->list], [$records[0]->subjectType, $records[0]->subjectId]);
        self::assertSame(['format' => 'csv', 'rows' => 3, 'account' => $this->account], $records[0]->after);
    }

    #[Requirement('INT-EXP-001')]
    #[Requirement('INT-EXP-002')]
    #[Requirement('INT-EXP-009')]
    #[Requirement('INT-EXP-014')]
    #[Requirement('INT-EXP-023')]
    public function test_a_list_is_exported_as_pdf_as_a_workbook_and_as_a_csv_for_spreadsheets(): void
    {
        [$pdf, $pdfType, $document] = self::file($this->export(['format' => 'pdf', 'paper' => 'a3', 'landscape' => '1', 'remark' => 'Für den Kirchenrat']));
        self::assertStringEndsWith('.pdf', $pdf);
        self::assertSame('application/pdf', $pdfType);
        self::assertStringStartsWith('%PDF-1.7', $document);
        self::assertStringContainsString('/MediaBox [0 0 1190.55 841.89]', $document);

        [$xlsx, $xlsxType, $workbook] = self::file($this->export(['format' => 'xlsx', 'columns' => 'all', 'end_columns' => '1']));
        self::assertStringEndsWith('.xlsx', $xlsx);
        self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $xlsxType);
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $workbook);
        $zip = new ZipArchive;
        self::assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);
        self::assertStringContainsString('Adventskonzert', $sheet);
        self::assertStringContainsString('Neujahrsap', $sheet);
        self::assertSame(1, substr_count($sheet, ' s="1"><is><t xml:space="preserve">Title</t>') + substr_count($sheet, ' s="1"><is><t xml:space="preserve">Titel</t>'), 'One header row.');

        [$csv, $csvType, $text] = self::file($this->export(['format' => 'csv_spreadsheet']));
        self::assertStringEndsWith('.csv', $csv);
        self::assertSame('text/csv; charset=utf-16le; header=present', $csvType);
        self::assertStringStartsWith("\xFF\xFE", $text);
        self::assertStringContainsString('Adventskonzert', mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE'));
    }

    #[Requirement('INT-EXP-003')]
    public function test_the_export_holds_the_rows_the_dates_or_the_pages_it_is_asked_for(): void
    {
        $rows = static fn (string $content): int => substr_count(trim($content), "\r\n");

        [$name, , $first] = self::file($this->export(['format' => 'csv', 'containment' => 'rows', 'rows' => 1]));
        self::assertSame(2, $rows($first), 'A note on the rows, the heading and one booking.');
        self::assertStringStartsWith(__('exports.note.rows', ['count' => 1]), $first);
        self::assertStringNotContainsString('Vesper', $first);
        self::assertStringContainsString('Adventskonzert', $first);

        [$named, , $december] = self::file($this->export(['format' => 'csv', 'containment' => 'dates', 'from' => '2026-12-21', 'until' => '2026-12-31']));
        self::assertStringContainsString('_2026-12-21-2026-12-31_', $named);
        self::assertStringContainsString('Vesper', $december);
        self::assertStringNotContainsString('Adventskonzert', $december);
        self::assertStringNotContainsString('Neujahrsapéro', $december);

        [, , $page] = self::file($this->export(['format' => 'csv', 'containment' => 'pages', 'first_page' => 1, 'last_page' => 1, 'view' => ['size' => '25']]));
        self::assertStringContainsString('Neujahrsapéro', $page);
        $this->export(['format' => 'csv', 'containment' => 'pages', 'first_page' => 2, 'last_page' => 3, 'view' => ['size' => '25']])
            ->assertSessionHasErrors(['containment' => __('exports.empty')]);
        self::assertNotSame('', $name);
    }

    #[Requirement('INT-EXP-004')]
    #[Requirement('INT-EXP-005')]
    public function test_a_pdf_names_people_by_their_abbreviation_and_rooms_by_their_building_when_asked(): void
    {
        $list = $this->listOf(['start', 'title', 'organizer', 'rooms']);
        [, , $short] = self::file($this->export(['format' => 'pdf', 'title' => 'Im Advent', 'remark' => 'Für den Kirchenrat'], $list));
        $lines = array_merge(...self::pdfPages($short));
        self::assertSame('Im Advent', $lines[0], 'The title the form gives.');
        self::assertContains('Für den Kirchenrat', $lines);
        self::assertContains('AMU', $lines);
        self::assertNotContains('Anna Muster', $lines);
        self::assertContains('STM-SAAL', $lines, 'A room by its code.');

        [, , $long] = self::file($this->export(['format' => 'pdf', 'long_names' => '1', 'buildings' => '1'], $list));
        $lines = array_merge(...self::pdfPages($long));
        self::assertContains('Anna Muster', $lines);
        self::assertNotContains('AMU', $lines);
        self::assertContains('Pfarreizentrum', $lines);
        self::assertNotContains('STM-SAAL', $lines);

        [, , $csv] = self::file($this->export(['format' => 'csv'], $list));
        self::assertStringContainsString('Anna Muster', $csv, 'A CSV names people in full.');
    }

    #[Requirement('INT-EXP-015')]
    public function test_a_workbook_can_end_with_the_end_date_the_end_time_and_the_duration(): void
    {
        [, , $workbook] = self::file($this->export(['format' => 'xlsx', 'end_columns' => '1'], $this->listOf(['title'])));
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $workbook);
        $zip = new ZipArchive;
        self::assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        foreach (['exports.column.end_date', 'exports.column.end_time', 'exports.column.duration'] as $key) {
            self::assertStringContainsString('<t xml:space="preserve">'.__($key).'</t>', $sheet);
        }
        // The concert ends on 20 December 2026, day 46376, at 19:30 after two and a half hours.
        self::assertStringContainsString('<c r="B2" s="3"><v>46376</v></c><c r="C2" t="inlineStr"><is><t xml:space="preserve">19:30</t></is></c><c r="D2" s="4"><v>0.1041666667</v></c>', $sheet);
    }

    #[Requirement('INT-EXP-012')]
    public function test_a_csv_holds_every_column_of_the_column_set_in_its_order(): void
    {
        $list = $this->listOf(['title', 'start', 'end', 'internal_remarks', 'organizer']);
        [, , $content] = self::file($this->export(['format' => 'csv'], $list));

        // The first line names the containment, the second the columns.
        $header = str_getcsv(explode("\r\n", $content)[1] ?? '', ',', '"', '');
        self::assertSame(array_map(static fn (string $attribute): string => (string) __('criteria.attribute.'.$attribute), ['title', 'start', 'end', 'internal_remarks', 'organizer']), $header);
        self::assertStringContainsString('Schlüssel beim Sakristan', $content);
    }

    #[Requirement('NFR-PRIV-019')]
    #[Requirement('FR-DIR-032')]
    public function test_an_export_holds_no_contact_data_of_the_people_it_names_and_records_who_made_it(): void
    {
        $anna = (int) DB::table('people')->where('first_name', 'Anna')->value('id');
        DB::table('people')->where('id', $anna)->update(['business_phone' => '+41 56 000 11 22', 'private_mobile' => '+41 79 000 33 44']);
        DB::table('person_emails')->insert(['person_id' => $anna, 'position' => 1, 'address' => 'anna.muster@example.ch']);
        $list = $this->listOf(['title', 'start', 'organizer', 'involved_persons']);

        foreach ([['format' => 'csv'], ['format' => 'csv', 'variant' => 'spreadsheet'], ['format' => 'xlsx', 'columns' => 'all']] as $form) {
            [, , $content] = self::file($this->export($form, $list));
            $text = $form['format'] === 'xlsx' ? self::sheet($content) : (string) mb_convert_encoding($content, 'UTF-8', mb_check_encoding($content, 'UTF-8') ? 'UTF-8' : 'UTF-16LE');
            self::assertStringContainsString('Muster', $text, 'The organizer is named.');
            foreach (['anna.muster@example.ch', '000 11 22', '000 33 44'] as $contact) {
                self::assertStringNotContainsString($contact, $text, 'No contact field leaves the system in an export.');
            }
        }
        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'exports.created'), 1, 10)->records;
        self::assertCount(3, $records);
        self::assertSame([$this->account], array_values(array_unique(array_map(static fn ($record): ?int => $record->actorAccount, $records))));
        self::assertSame('2026-12-10 09:00', $records[0]->occurredAt->format('Y-m-d H:i'));
    }

    #[Requirement('INT-EXP-012')]
    #[Requirement('INT-EXP-019')]
    public function test_an_export_leaves_out_what_the_reader_may_not_read_and_says_so(): void
    {
        $list = $this->listOf(['start', 'title', 'internal_remarks']);
        [, , $own] = self::file($this->export(['format' => 'csv'], $list));
        self::assertStringContainsString('Schlüssel beim Sakristan', $own);
        self::assertStringNotContainsString(__('exports.note.fields_left_out'), $own);

        $this->actingAs(AccountFactory::new()->withTwoFactor()->create());
        [, , $other] = self::file($this->export(['format' => 'csv'], $list));
        self::assertStringNotContainsString('Schlüssel', $other);
        self::assertStringEndsWith(__('exports.note.fields_left_out')."\r\n", $other);
    }

    #[Requirement('INT-EXP-021')]
    public function test_a_wrong_form_an_empty_export_and_one_over_the_cap_are_refused(): void
    {
        $this->export(['format' => 'docx'])->assertSessionHasErrors('format');
        $this->export(['format' => 'csv', 'containment' => 'dates', 'from' => '2026-12-31', 'until' => '2026-12-01'])->assertSessionHasErrors('until');
        $this->export(['format' => 'csv', 'containment' => 'pages', 'first_page' => 3, 'last_page' => 2])->assertSessionHasErrors('last_page');
        $this->export(['format' => 'pdf', 'paper' => 'b5'])->assertSessionHasErrors('paper');
        $this->export(['format' => 'csv', 'title' => str_repeat('a', 121)])->assertSessionHasErrors('title');
        $this->export(['format' => 'csv', 'containment' => 'dates', 'from' => '2030-01-01', 'until' => '2030-01-31'])
            ->assertSessionHasErrors(['containment' => __('exports.empty')]);

        $this->app->make(ExportSettings::class)->change(100, 7);
        $this->many(98);
        $this->export(['format' => 'csv'])->assertSessionHasErrors(['containment' => __('exports.over_cap', ['cap' => 100, 'rows' => 101])]);
        self::file($this->export(['format' => 'csv', 'containment' => 'rows', 'rows' => 100]));
    }

    #[Requirement('INT-EXP-020')]
    #[Requirement('NFR-PERF-014')]
    public function test_a_large_export_is_made_in_the_background_and_waits_on_the_exports_page(): void
    {
        $this->many(ExportSettings::AT_ONCE);

        $this->export(['format' => 'csv'])->assertSessionHasNoErrors()->assertRedirect(route('exports.index'));
        // The drain after the response has made the file already; a later drain finds nothing to do.
        self::assertSame(0, $this->app->make(Drain::class)->run()->jobs);

        $id = 0;
        $this->get(route('exports.index'))->assertInertia(function (Assert $page) use (&$id): void {
            $page->component('exports/Exports')->where('files.0.title', 'Anlässe')->where('files.0.state', 'ready')->where('files.0.rows', 2003)->where('waiting.exports', 1)->where('days', 7);
            $id = $page->toArray()['props']['files'][0]['id'];
        });
        self::assertIsInt($id);

        $download = $this->get(route('exports.show', ['file' => $id]))->assertOk();
        self::assertInstanceOf(StreamedResponse::class, $download->baseResponse);
        self::assertMatchesRegularExpression('/^attachment; filename=Anlasse_[A-Za-z-]+_20261210-1000\.csv$/', (string) $download->headers->get('Content-Disposition'));
        $content = $download->streamedContent();
        self::assertSame(2005, substr_count($content, "\r\n"), 'A note, the heading and every booking.');
        self::assertStringContainsString('Probe 1999', $content);
        $this->get(route('exports.index'))->assertInertia(fn (Assert $page) => $page->where('waiting.exports', 0));

        $other = AccountFactory::new()->withTwoFactor()->create();
        $this->actingAs($other)->get(route('exports.show', ['file' => $id]))->assertNotFound();
        $this->delete(route('exports.destroy', ['file' => $id]))->assertRedirect(route('exports.index'));
        $this->get(route('exports.index'))->assertInertia(fn (Assert $page) => $page->where('files', []));

        $this->actingAs($this->reader);
        $this->get(route('exports.index'))->assertInertia(fn (Assert $page) => $page->has('files', 1));
        $this->delete(route('exports.destroy', ['file' => $id]))->assertRedirect(route('exports.index'));
        $this->get(route('exports.index'))->assertInertia(fn (Assert $page) => $page->where('files', []));
        $this->get(route('exports.show', ['file' => $id]))->assertNotFound();
    }

    #[Requirement('INT-EXP-021')]
    #[Requirement('NFR-OPS-015')]
    public function test_an_administrator_sets_the_cap_and_the_period_and_sees_the_storage(): void
    {
        $administrator = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($administrator->id, [new Grant(Permission::AdministerTenant)]);
        $this->actingAs($administrator);

        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('exports.cap', 20_000)->where('exports.days', 7)->where('exports.capRange', [100, 100_000])->where('exports.bytes', 0));
        $this->put(route('admin.settings.export_rules'), ['cap' => 5000, 'days' => 14])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings.edit'));
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('exports.cap', 5000)->where('exports.days', 14));

        $this->put(route('admin.settings.export_rules'), ['cap' => 50, 'days' => 31])->assertSessionHasErrors(['cap', 'days']);
        self::assertSame([5000, 14], [$this->app->make(ExportSettings::class)->cap(), $this->app->make(ExportSettings::class)->days()]);

        $this->actingAs($this->reader)->put(route('admin.settings.export_rules'), ['cap' => 200, 'days' => 2])->assertForbidden();
    }
}
