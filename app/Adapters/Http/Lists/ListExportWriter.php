<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\TableFiles;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedList;
use App\Platform\Audit\AuditTrail;
use App\Platform\Export\ExportFileName;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;

/**
 * Writes the file of a list export into a temporary file, names it and records it (INT-EXP-001,
 * INT-EXP-011, INT-EXP-014, INT-EXP-022, INT-EXP-026, ADR-0103 items 3, 4, 8 and 12). The request
 * answers with it at once, or the background keeps it.
 */
final readonly class ListExportWriter
{
    public function __construct(
        private ListExport $export,
        private TableFiles $files,
        private Regional $regional,
        private Clock $clock,
        private AuditTrail $audit,
    ) {}

    public function write(SavedList $list, ListExportPlan $plan, ListReader $reader, ExportRequest $request): WrittenExport
    {
        $table = $this->export->table($plan, $reader, $request);
        [$path, $type, $rows] = $this->files->write($table, $request->format, $request->paper, $request->landscape, $request->remark, $this->export->weights($plan), $this->export->groupColumn($plan));
        $period = match ($request->containment) {
            'dates' => ($request->from ?? '').'--'.($request->until ?? ''),
            'pages' => TableFiles::word('exports.name.pages', ['first' => $request->firstPage, 'last' => $request->lastPage]),
            'rows' => TableFiles::word('exports.name.rows', ['count' => $plan->limit]),
            default => null,
        };
        $name = ExportFileName::of($list->name ?? '', TableFiles::word('exports.name.list'), $period, $this->clock->now(), $this->regional->current()->timeZone, $request->extension());
        // The record names what was exported, never a value of it (INT-EXP-026, NFR-PRIV-019).
        $this->audit->record('exports.created', 'list', $list->id, null, ['format' => $request->format, 'rows' => $rows, 'account' => $reader->account]);

        return new WrittenExport($path, $name, $type, $rows);
    }
}
