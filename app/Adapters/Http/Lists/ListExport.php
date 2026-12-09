<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\PrintChannelColumns;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Export\ExportCell;
use App\Platform\Export\ExportTable;
use App\Platform\Localisation\Regional;
use DateTimeImmutable;
use DateTimeZone;
use Generator;

/**
 * The rows of a list as a file holds them (INT-EXP-001, INT-EXP-003 to INT-EXP-005, INT-EXP-012 to
 * INT-EXP-015, INT-EXP-019, ADR-0103 items 1, 2 and 5): the result its reader sees, through the same
 * view, columns and cells as the result view, contained as asked and turned into text, instants and
 * numbers. A column the reader may not read is left out and named; a field withheld from the reader
 * on a row is empty there, and the file says so at its end.
 */
final readonly class ListExport
{
    /** Bookings read at a time while a file is written. */
    private const int CHUNK = 250;

    /** The columns whose fields some readers do not see on some bookings (ADR-0095 item 1). */
    private const array WITHHELD = ['internal_remarks', 'organizer', 'involved_persons', 'assigned_person_absent'];

    public function __construct(
        private ListResults $results,
        private ListEvaluation $evaluation,
        private Bookings $bookings,
        private ListCells $cells,
        private ListMarks $marks,
        private PrintChannelColumns $channelColumns,
        private BookingCatalogs $catalogs,
        private People $people,
        private Regional $regional,
    ) {}

    /** What the request covers; null when the list has no definition to read. */
    public function plan(SavedList $list, ListReader $reader, ViewState $state, ExportRequest $request): ?ListExportPlan
    {
        if ($list->definition === null) {
            return null;
        }
        $mine = $this->marks->columns($reader, $list->id);
        $channel = $mine === null && $list->printChannel !== null ? $this->channelColumns->of($list->printChannel) : null;
        $definition = $request->everyColumn() ? $list->definition : ListResults::inColumnsOf($list->definition, $mine ?? $channel);
        $entries = $this->results->entries();
        [$view, $sort] = $this->results->view($definition, $reader, $state, $entries);
        if ($request->containment === 'dates') {
            $view = new ListView($view->reader, $view->sort, $view->rankings, true, $view->text, $view->parish, $request->from, $request->until);
        }
        $total = $this->evaluation->count($definition, $view);
        [$offset, $limit] = match ($request->containment) {
            'rows' => [0, min($request->rows, $total)],
            'pages' => [min($total, ($request->firstPage - 1) * $state->size), max(0, min($total - ($request->firstPage - 1) * $state->size, ($request->lastPage - $request->firstPage + 1) * $state->size))],
            default => [0, $total],
        };
        [$shown, $omitted] = $this->results->columnsOf($definition, $entries);
        if ($request->buildings && isset($entries['buildings'])) {
            // A location shows the buildings instead of the rooms (INT-EXP-005); the heading stays.
            $shown = array_map(static fn (array $pair): array => $pair[1]->name === 'rooms' ? [$pair[0], $entries['buildings']] : $pair, $shown);
        }

        return new ListExportPlan($list->name ?? '', $definition, $view, $offset, $limit, $total, $shown, $omitted, $sort[0]->attribute === 'start');
    }

    /** The table of the plan, for the reader, as the request asks. */
    public function table(ListExportPlan $plan, ListReader $reader, ExportRequest $request): ExportTable
    {
        $headings = array_map(fn (array $pair): string => $this->results->heading($pair[0], $pair[1]), $plan->shown);
        $extra = $request->format === ExportRequest::XLSX && $request->endColumns;
        if ($extra) {
            // End date, end time and duration (INT-EXP-015).
            $headings = [...$headings, self::word('exports.column.end_date'), self::word('exports.column.end_time'), self::word('exports.column.duration')];
        }
        $notes = [];
        if ($plan->omitted !== []) {
            $notes[] = self::word('exports.note.columns_left_out', ['columns' => implode(', ', $plan->omitted)]);
        }
        $notes[] = match ($request->containment) {
            'rows' => self::word('exports.note.rows', ['count' => $plan->limit]),
            'dates' => self::word('exports.note.dates', ['from' => $request->from ?? '', 'until' => $request->until ?? '']),
            'pages' => self::word('exports.note.pages', ['first' => $request->firstPage, 'last' => $request->lastPage]),
            default => self::word('exports.note.all', ['count' => $plan->limit]),
        };
        $withheld = new WithheldFields;

        return new ExportTable(
            $request->title === '' ? $plan->name : $request->title,
            $headings,
            $this->rows($plan, $reader, $request, $extra, $withheld),
            $notes,
            static fn (): array => $withheld->any ? [self::word('exports.note.fields_left_out')] : [],
        );
    }

    /** @return list<int> the share of the page width of each column of a PDF: 1, 2 or 3 */
    public function weights(ListExportPlan $plan): array
    {
        return array_map(static fn (array $pair): int => match ($pair[0]->width ?? ListResults::width($pair[1])) {
            'narrow' => 1,
            'medium' => 2,
            default => 3,
        }, $plan->shown);
    }

    /** The column whose start groups the rows of a PDF by month and week, if the result runs by its start. */
    public function groupColumn(ListExportPlan $plan): ?int
    {
        if (! $plan->byStart) {
            return null;
        }
        foreach ($plan->shown as $index => $pair) {
            if ($pair[1]->name === 'start') {
                return $index;
            }
        }

        return null;
    }

    /** @return Generator<int, list<ExportCell>> */
    private function rows(ListExportPlan $plan, ListReader $reader, ExportRequest $request, bool $extra, WithheldFields $withheld): Generator
    {
        $entries = array_map(static fn (array $pair): Criterion => $pair[1], $plan->shown);
        $attributes = array_map(static fn (Criterion $entry): string => $entry->name, $entries);
        $statuses = [];
        foreach (in_array('rental_status', $attributes, true) ? $this->catalogs->entries(CatalogKind::RentalStatus) : [] as $status) {
            $statuses[$status->id] = $status->name ?? $status->key ?? '';
        }
        $short = $request->format === ExportRequest::PDF && ! $request->longNames;
        $zone = new DateTimeZone($this->regional->current()->timeZone);
        $checked = array_intersect($attributes, self::WITHHELD) !== [];
        for ($done = 0; $done < $plan->limit; $done += self::CHUNK) {
            $found = $this->bookings->some($this->evaluation->page($plan->definition, $plan->offset + $done, min(self::CHUNK, $plan->limit - $done), $plan->view));
            if ($found === []) {
                return;
            }
            $cells = $this->cells->of($found, $entries, $reader->account);
            $abbreviations = $short ? $this->abbreviations($cells) : [];
            foreach ($found as $booking) {
                if ($checked && ! $withheld->any && $this->withholds($booking, $reader->account, $attributes)) {
                    $withheld->any = true;
                }
                $row = [];
                foreach ($cells[$booking->id] ?? [] as $index => $cell) {
                    $row[] = $this->cell($cell, $attributes[$index] ?? '', $booking, $statuses, $abbreviations);
                }
                if ($extra) {
                    $end = DateTimeImmutable::createFromInterface($booking->endsAt)->setTimezone($zone);
                    $row[] = ExportCell::day($end->format('Y-m-d'));
                    $row[] = ExportCell::text($end->format('H:i'));
                    $row[] = ExportCell::minutes(intdiv($booking->endsAt->getTimestamp() - $booking->startsAt->getTimestamp(), 60));
                }
                yield $row;
            }
        }
    }

    /**
     * One cell as the file holds it: states and symbols as words (INT-EXP-013), people by their
     * abbreviation where asked (INT-EXP-004).
     *
     * @param  array<string, mixed>  $cell
     * @param  array<int, string>  $statuses
     * @param  array<int, string>  $abbreviations
     */
    private function cell(array $cell, string $attribute, Booking $booking, array $statuses, array $abbreviations): ExportCell
    {
        $value = $cell['v'] ?? '';
        $text = is_scalar($value) ? (string) $value : '';

        return match ($cell['t'] ?? 'text') {
            'instant' => ExportCell::instant(is_numeric($value) ? (int) $value : 0),
            'state' => ExportCell::text(match (true) {
                $attribute === 'status' && $booking->status !== null => self::word('bookings.status.'.$booking->status->value),
                $attribute === 'rental_status' => $statuses[$booking->rentalStatus ?? 0] ?? '',
                default => '',
            }),
            'approval' => ExportCell::text(self::word('bookings.approval.state.'.$text)),
            'badges' => ExportCell::text(implode(', ', array_map(
                static fn (mixed $badge): string => is_array($badge) && is_string($badge['label'] ?? null) ? $badge['label'] : '',
                is_array($cell['badges'] ?? null) ? $cell['badges'] : [],
            ))),
            default => ExportCell::text($abbreviations !== [] && is_array($cell['people'] ?? null) && $attribute !== 'assigned_person_absent'
                ? implode(', ', array_map(static fn (mixed $person): string => is_array($person) && is_int($person['id'] ?? null) ? ($abbreviations[$person['id']] ?? '') : '', $cell['people']))
                : $text),
        };
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $cells
     * @return array<int, string>
     */
    private function abbreviations(array $cells): array
    {
        $ids = [];
        foreach ($cells as $row) {
            foreach ($row as $cell) {
                foreach (is_array($cell['people'] ?? null) ? $cell['people'] : [] as $person) {
                    if (is_array($person) && is_int($person['id'] ?? null)) {
                        $ids[$person['id']] = $person['id'];
                    }
                }
            }
        }

        return $ids === [] ? [] : $this->people->abbreviations(array_values($ids));
    }

    /** @param  list<string>  $attributes */
    private function withholds(Booking $booking, int $account, array $attributes): bool
    {
        if ($this->bookings->access($booking, $account)->internal) {
            return false;
        }

        return (in_array('internal_remarks', $attributes, true) && ($booking->internalRemarks ?? '') !== '')
            || ($booking->contactInternalOnly && array_intersect($attributes, ['organizer', 'involved_persons', 'assigned_person_absent']) !== []);
    }

    /** @param  array<string, int|string>  $replace */
    private static function word(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
