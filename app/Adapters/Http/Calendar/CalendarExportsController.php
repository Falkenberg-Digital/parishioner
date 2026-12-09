<?php

declare(strict_types=1);

namespace App\Adapters\Http\Calendar;

use App\Adapters\Http\Lists\ListReaders;
use App\Adapters\Http\TableFiles;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\CalendarMonths;
use App\Modules\Lists\Contracts\CalendarWeeks;
use App\Platform\Audit\AuditTrail;
use App\Platform\Export\ExportCell;
use App\Platform\Export\ExportFileName;
use App\Platform\Export\ExportTable;
use App\Platform\Export\Pdf\PdfDocument;
use App\Platform\Export\Pdf\PdfYear;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Files of the calendar (ADR-0103 item 10): the bookings of the displayed period of a view as a
 * table (FR-CAL-062), and the year view as a PDF of twelve month columns, in its calendar or heat
 * map mode, with the tenant's public and school holidays (INT-EXP-016). What the address does not
 * say, the format and the paper, comes from the account's default export profile (FR-CAL-062
 * criterion 4, ADR-0103 item 11).
 */
final readonly class CalendarExportsController
{
    public const array VIEWS = ['week', 'month', 'day', 'year'];

    public function __construct(
        private ListReaders $readers,
        private CalendarLists $lists,
        private CalendarContent $content,
        private Parishes $parishes,
        private Regional $regional,
        private Clock $clock,
        private TableFiles $files,
        private AuditTrail $audit,
        private ExportProfiles $profiles,
    ) {}

    /** The bookings of the period the view shows, in the format asked for; refused when there are none. */
    public function period(Request $request): RedirectResponse|BinaryFileResponse
    {
        $input = Validator::make($request->only(['view', 'format', 'paper', 'landscape']), [
            'view' => ['required', Rule::in(self::VIEWS)],
            'format' => ['nullable', Rule::in(TableFiles::FORMATS)],
            'paper' => ['nullable', Rule::in(array_keys(PdfDocument::FORMATS))],
            'landscape' => ['boolean'],
        ])->validate();
        $view = is_string($input['view']) ? $input['view'] : 'week';
        $query = $request->except(['view', 'format', 'paper', 'landscape']);
        $state = CalendarState::read($query);
        $reader = $this->readers->of($request);
        $profile = $this->profiles->default($reader->account)->file ?? [];
        $format = $input['format'] ?? $profile['format'] ?? null;
        $format = is_string($format) && in_array($format, TableFiles::FORMATS, true) ? $format : TableFiles::PDF;
        [$date] = CalendarWeeks::within($state->date ?? $this->today());
        $days = match ($view) {
            'week' => CalendarWeeks::days($date, $this->regional->current()->weekStart),
            'month' => CalendarMonths::days($date),
            'year' => CalendarMonths::year($date),
            default => [$date],
        };
        [$first, $last] = [$days[0], $days[count($days) - 1]];
        // The week view shows the weekly agenda's list when none is asked for; the others the main list.
        $list = $this->lists->shown($reader, $state->list, $view === 'week');
        $result = $list->definition === null ? null : $this->content->bookings($list->definition, $reader, $state, $first, $last);
        if ($result === null || $result['bookings'] === []) {
            // Nothing to export is said, not answered with an empty file (FR-CAL-062 criterion 3).
            Inertia::flash('toast', ['type' => 'error', 'message' => TableFiles::word('calendar.export.empty')]);

            return redirect()->route('calendar.'.$view, $query);
        }
        $parish = $state->parish === null ? TableFiles::word('calendar.export.all_parishes') : $this->parishName($state->parish);
        $notes = [
            // What the file was made from (FR-CAL-062 criterion 2).
            TableFiles::word('calendar.export.source', ['list' => $list->name ?? '', 'parish' => $parish, 'first' => $first, 'last' => $last]),
            TableFiles::word($state->cancelled ? 'calendar.export.with_cancelled' : 'calendar.export.without_cancelled'),
        ];
        if ($result['complete'] !== null) {
            $notes[] = TableFiles::word('calendar.bound', ['count' => count($result['bookings']), 'day' => $result['complete']]);
        }
        $headings = array_map(static fn (string $key): string => TableFiles::word($key), ['bookings.field.start', 'bookings.field.end', 'bookings.field.title', 'bookings.field.kind', 'bookings.field.status', 'bookings.field.rooms']);
        $rows = array_map(static fn (array $booking): array => [
            ExportCell::instant(self::at($booking['start'] ?? null)),
            ExportCell::instant(self::at($booking['end'] ?? null)),
            ExportCell::text(is_string($booking['title'] ?? null) ? $booking['title'] : ''),
            ExportCell::text(TableFiles::word('bookings.kind.'.(is_string($booking['kind'] ?? null) ? $booking['kind'] : ''))),
            ExportCell::text(is_string($booking['status'] ?? null) ? TableFiles::word('bookings.status.'.$booking['status']) : ''),
            ExportCell::text(is_array($booking['rooms'] ?? null) ? implode(', ', array_filter($booking['rooms'], is_string(...))) : ''),
        ], $result['bookings']);
        $title = $list->name ?? TableFiles::word('nav.calendar');
        [$path, $type, $count] = $this->files->write(new ExportTable($title, $headings, $rows, $notes), $format, self::paper($input['paper'] ?? null, $profile), (bool) ($input['landscape'] ?? $profile['landscape'] ?? false), '', [2, 2, 3, 1, 1, 2], 0);
        $this->audit->record('exports.created', 'calendar', null, null, ['format' => $format, 'rows' => $count, 'account' => $reader->account]);
        $name = ExportFileName::of($title, TableFiles::word('calendar.export.name'), $first.'--'.$last, $this->clock->now(), $this->regional->current()->timeZone, TableFiles::extension($format));

        return TableFiles::download($path, $name, $type);
    }

    /** The year view as a PDF on one landscape page (INT-EXP-016). */
    public function year(Request $request): BinaryFileResponse
    {
        $query = $request->except(['paper']);
        $state = CalendarState::read($query);
        $reader = $this->readers->of($request);
        $paper = self::paper($request->query('paper'), $this->profiles->default($reader->account)->file ?? []);
        [$date] = CalendarWeeks::within($state->date ?? $this->today());
        $days = CalendarMonths::year($date);
        $year = (int) substr($date, 0, 4);
        $list = $this->lists->shown($reader, $state->list, false);
        $result = $list->definition === null ? null : $this->content->bookings($list->definition, $reader, $state, $days[0], $days[count($days) - 1]);
        $bookings = [];
        foreach ($result['bookings'] ?? [] as $booking) {
            foreach ($this->daysOf($booking, $year) as $day) {
                $bookings[$day][] = is_string($booking['title'] ?? null) ? $booking['title'] : '';
            }
        }
        // The public and school holidays always, whatever the view shows (INT-EXP-016 criterion 3).
        $holidays = [];
        foreach ($this->content->entries($days, [CalendarDayKind::PublicHoliday, CalendarDayKind::SchoolHoliday], $state->parish) as $day => $entries) {
            $holidays[$day] = implode(', ', array_unique(array_column($entries, 'label')));
        }
        $title = TableFiles::word('calendar.export.year_title', ['list' => $list->name ?? '', 'year' => $year]);
        $document = new PdfDocument($paper, true, TableFiles::font('DejaVuSans'), TableFiles::font('DejaVuSans-Bold'), $title);
        (new PdfYear)->write($document, $title, $year, $bookings, $holidays, $state->mode === CalendarState::HEAT, app()->getLocale(), TableFiles::word('calendar.export.more'));
        $path = (string) tempnam(sys_get_temp_dir(), 'export');
        file_put_contents($path, $document->output());
        $this->audit->record('exports.created', 'calendar', null, null, ['format' => TableFiles::PDF, 'rows' => count($result['bookings'] ?? []), 'account' => $reader->account]);
        $name = ExportFileName::of($list->name ?? '', TableFiles::word('calendar.export.year_name'), (string) $year, $this->clock->now(), $this->regional->current()->timeZone, 'pdf');

        return TableFiles::download($path, $name, 'application/pdf');
    }

    /**
     * The local days of the year a booking occupies: from the day of its start to the day of its end,
     * without the end's day when it ends at midnight.
     *
     * @param  array<string, mixed>  $booking
     * @return list<string>
     */
    private function daysOf(array $booking, int $year): array
    {
        $start = is_array($booking['start'] ?? null) && is_string($booking['start']['day'] ?? null) ? $booking['start']['day'] : null;
        $end = is_array($booking['end'] ?? null) && is_string($booking['end']['day'] ?? null) ? $booking['end']['day'] : $start;
        if ($start === null || $end === null) {
            return [];
        }
        if ($end > $start && is_array($booking['end'] ?? null) && ($booking['end']['minute'] ?? null) === 0) {
            $end = (new DateTimeImmutable($end.' 12:00:00', new DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
        }
        $days = [];
        for ($day = $start; $day <= $end && count($days) < 366; $day = (new DateTimeImmutable($day.' 12:00:00', new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d')) {
            if ((int) substr($day, 0, 4) === $year) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * The paper the address asks for, else the profile's, else A4.
     *
     * @param  array<string, bool|int|string|null>  $profile
     */
    private static function paper(mixed $asked, array $profile): string
    {
        foreach ([$asked, $profile['paper'] ?? null] as $paper) {
            if (is_string($paper) && isset(PdfDocument::FORMATS[$paper])) {
                return $paper;
            }
        }

        return 'a4';
    }

    private static function at(mixed $moment): int
    {
        return is_array($moment) && is_int($moment['at'] ?? null) ? $moment['at'] : 0;
    }

    private function parishName(int $parish): string
    {
        foreach ($this->parishes->all() as $summary) {
            if ($summary->id === $parish) {
                return $summary->name;
            }
        }

        return '';
    }

    private function today(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone($this->regional->current()->timeZone))->format('Y-m-d');
    }
}
