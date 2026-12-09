<?php

declare(strict_types=1);

namespace App\Adapters\Http\Absences;

use App\Adapters\Http\Administration\StaffGroupsController;
use App\Adapters\Http\SignedIn;
use App\Adapters\Http\TableFiles;
use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\SetupEntry;
use App\Modules\People\Contracts\SetupKind;
use App\Platform\Audit\AuditTrail;
use App\Platform\Export\ExportCell;
use App\Platform\Export\ExportFileName;
use App\Platform\Export\ExportTable;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The absences of one staff group for a month or a year as a PDF or CSV file (FR-ABS-025,
 * INT-EXP-018, ADR-0103 item 10): a line for each range, with the person and the type, cut to the
 * period, and only what the account may read. A group the account may not read is refused.
 */
final readonly class AbsenceExportsController
{
    public const array FORMATS = [TableFiles::PDF, 'csv'];

    public function __construct(
        private AbsenceBook $book,
        private AbsenceSetup $setup,
        private TableFiles $files,
        private AuditTrail $audit,
        private Regional $regional,
        private Clock $clock,
    ) {}

    public function file(Request $request): BinaryFileResponse
    {
        $input = Validator::make($request->only(['group', 'month', 'year', 'format']), [
            'group' => ['required', 'integer'],
            'month' => ['nullable', 'required_without:year', 'date_format:Y-m'],
            'year' => ['nullable', 'required_without:month', 'integer', 'between:1900,2999'],
            'format' => ['required', Rule::in(self::FORMATS)],
        ])->validate();
        $account = SignedIn::account($request);
        $group = (int) (is_numeric($input['group'] ?? null) ? $input['group'] : 0);
        $entry = $this->group($group);
        if ($entry === null || ! $this->book->reach($account)->reads($group)) {
            // Offered only for a group whose absences the account may read (FR-ABS-025 criterion 3).
            throw new AccessDeniedHttpException;
        }
        $month = is_string($input['month'] ?? null) ? $input['month'] : null;
        $year = is_numeric($input['year'] ?? null) ? (string) $input['year'] : null;
        [$first, $last, $period] = $month !== null
            ? [$month.'-01', (new DateTimeImmutable($month.'-01'))->modify('last day of this month')->format('Y-m-d'), $month]
            : [$year.'-01-01', $year.'-12-31', (string) $year];
        $rows = [];
        foreach ($this->book->between([$group], $first, $last, $account) as $record) {
            foreach ($record->ranges as [$from, $to]) {
                if ($to < $first || $from > $last) {
                    continue;
                }
                $rows[] = [ExportCell::text($record->name), ExportCell::text($record->typeLabel), ExportCell::day(max($from, $first)), ExportCell::day(min($to, $last))];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$a[0]->value, $a[2]->value] <=> [$b[0]->value, $b[2]->value]);
        $name = StaffGroupsController::shown($entry);
        $format = is_string($input['format'] ?? null) ? $input['format'] : TableFiles::PDF;
        $table = new ExportTable(
            TableFiles::word('absences.export.title', ['group' => $name, 'period' => $period]),
            array_map(static fn (string $key): string => TableFiles::word($key), ['absences.export.person', 'absences.export.type', 'absences.export.first', 'absences.export.last']),
            $rows,
            [TableFiles::word('absences.export.source', ['group' => $name, 'first' => $first, 'last' => $last])],
        );
        [$path, $type, $count] = $this->files->write($table, $format, weights: [3, 2, 1, 1]);
        $this->audit->record('exports.created', 'absences', (string) $group, null, ['format' => $format, 'rows' => $count, 'account' => $account]);
        $file = ExportFileName::of($name, TableFiles::word('absences.export.name'), $period, $this->clock->now(), $this->regional->current()->timeZone, TableFiles::extension($format));

        return TableFiles::download($path, $file, $type);
    }

    private function group(int $id): ?SetupEntry
    {
        foreach ($this->setup->entries(SetupKind::StaffGroup) as $entry) {
            if ($entry->id === $id) {
                return $entry;
            }
        }

        return null;
    }
}
