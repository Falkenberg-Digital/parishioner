<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedList;
use App\Platform\Audit\AuditTrail;
use App\Platform\Export\Csv;
use App\Platform\Export\ExportFileName;
use App\Platform\Export\ExportFormat;
use App\Platform\Export\Pdf\PdfDocument;
use App\Platform\Export\Pdf\PdfTable;
use App\Platform\Export\Pdf\TrueTypeFont;
use App\Platform\Export\Xlsx;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use RuntimeException;

/**
 * Writes the file of a list export into a temporary file, names it and records it (INT-EXP-001,
 * INT-EXP-011, INT-EXP-014, INT-EXP-022, INT-EXP-026, ADR-0103 items 3, 4, 8 and 12). The request
 * answers with it at once, or the background keeps it.
 */
final readonly class ListExportWriter
{
    public function __construct(
        private ListExport $export,
        private Regional $regional,
        private Clock $clock,
        private AuditTrail $audit,
    ) {}

    public function write(SavedList $list, ListExportPlan $plan, ListReader $reader, ExportRequest $request): WrittenExport
    {
        $path = tempnam(sys_get_temp_dir(), 'export');
        if ($path === false) {
            throw new RuntimeException('No temporary file for an export.');
        }
        $zone = $this->regional->current()->timeZone;
        $format = new ExportFormat(app()->getLocale(), $zone);
        $table = $this->export->table($plan, $reader, $request);
        if ($request->format === ExportRequest::XLSX) {
            $rows = Xlsx::write($path, $table, $zone);
            $type = Xlsx::CONTENT_TYPE;
        } elseif ($request->format === ExportRequest::PDF) {
            $document = new PdfDocument($request->paper, $request->landscape, self::font('DejaVuSans'), self::font('DejaVuSans-Bold'), $table->title);
            $rows = (new PdfTable(
                $document,
                $format,
                $this->export->weights($plan),
                $this->export->groupColumn($plan),
                static fn (int $page): string => self::word('exports.pdf.page', ['page' => $page]),
                static fn (int $week, int $year): string => self::word('lists.separator.week', ['week' => $week, 'year' => $year]),
                static fn (array $columns): string => self::word('exports.note.columns_left_out', ['columns' => implode(', ', $columns)]),
            ))->write($table, $request->remark);
            file_put_contents($path, $document->output());
            $type = 'application/pdf';
        } else {
            $out = fopen($path, 'wb');
            if ($out === false) {
                throw new RuntimeException('The export could not be written.');
            }
            $spreadsheet = $request->format === Csv::SPREADSHEET;
            $rows = Csv::write($out, $table, $format, $spreadsheet);
            fclose($out);
            $type = Csv::contentType($spreadsheet);
        }
        $period = match ($request->containment) {
            'dates' => ($request->from ?? '').'--'.($request->until ?? ''),
            'pages' => self::word('exports.name.pages', ['first' => $request->firstPage, 'last' => $request->lastPage]),
            'rows' => self::word('exports.name.rows', ['count' => $plan->limit]),
            default => null,
        };
        $name = ExportFileName::of($list->name ?? '', self::word('exports.name.list'), $period, $this->clock->now(), $zone, $request->extension());
        // The record names what was exported, never a value of it (INT-EXP-026, NFR-PRIV-019).
        $this->audit->record('exports.created', 'list', $list->id, null, ['format' => $request->format, 'rows' => $rows, 'account' => $reader->account]);

        return new WrittenExport($path, $name, $type, $rows);
    }

    private static function font(string $name): TrueTypeFont
    {
        return TrueTypeFont::file(resource_path('fonts/'.$name.'.ttf'));
    }

    /** @param  array<string, int|string>  $replace */
    private static function word(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
