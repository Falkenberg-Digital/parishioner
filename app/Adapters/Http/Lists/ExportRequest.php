<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\TableFiles;
use App\Platform\Export\Csv;
use App\Platform\Export\Pdf\PdfDocument;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * What an account asks of a file export of a list (INT-EXP-002 to INT-EXP-005, INT-EXP-009,
 * INT-EXP-014, INT-EXP-015, ADR-0103 items 2 to 5): the format, the columns, the containment and the
 * document and display options. It is read from a form and kept as an array for the background.
 */
final readonly class ExportRequest
{
    public const string PDF = TableFiles::PDF;

    public const string XLSX = TableFiles::XLSX;

    public const array FORMATS = TableFiles::FORMATS;

    public const array CONTAINMENTS = ['none', 'rows', 'dates', 'pages'];

    public const int TITLE_LENGTH = 120;

    public const int REMARK_LENGTH = 1000;

    public function __construct(
        public string $format,
        public bool $allColumns = false,
        public string $containment = 'none',
        public int $rows = 0,
        public ?string $from = null,
        public ?string $until = null,
        public int $firstPage = 1,
        public int $lastPage = 1,
        public string $paper = 'a4',
        public bool $landscape = false,
        public string $title = '',
        public string $remark = '',
        public bool $longNames = false,
        public bool $buildings = false,
        public bool $endColumns = false,
    ) {}

    /**
     * Reads the form; throws the validation error of the first wrong field.
     *
     * @param  array<array-key, mixed>  $input
     */
    public static function read(array $input): self
    {
        $valid = Validator::make($input, [
            'format' => ['required', Rule::in(self::FORMATS)],
            'columns' => ['nullable', Rule::in(['shown', 'all'])],
            'containment' => ['nullable', Rule::in(self::CONTAINMENTS)],
            'rows' => ['required_if:containment,rows', 'nullable', 'integer', 'min:1', 'max:100000'],
            'from' => ['required_if:containment,dates', 'nullable', 'date_format:Y-m-d'],
            'until' => ['required_if:containment,dates', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'first_page' => ['required_if:containment,pages', 'nullable', 'integer', 'min:1', 'max:100000'],
            'last_page' => ['required_if:containment,pages', 'nullable', 'integer', 'min:1', 'max:100000', 'gte:first_page'],
            'paper' => ['nullable', Rule::in(array_keys(PdfDocument::FORMATS))],
            'landscape' => ['boolean'],
            'title' => ['nullable', 'string', 'max:'.self::TITLE_LENGTH],
            'remark' => ['nullable', 'string', 'max:'.self::REMARK_LENGTH],
            'long_names' => ['boolean'],
            'buildings' => ['boolean'],
            'end_columns' => ['boolean'],
        ])->validate();
        $text = static fn (string $key): string => is_string($valid[$key] ?? null) ? trim($valid[$key]) : '';
        $number = static fn (string $key, int $default): int => is_numeric($valid[$key] ?? null) ? (int) $valid[$key] : $default;
        $flag = static fn (string $key): bool => (bool) ($valid[$key] ?? false);
        $containment = $text('containment') === '' ? 'none' : $text('containment');

        return new self(
            $text('format'),
            $text('columns') === 'all',
            $containment,
            $number('rows', 0),
            $containment === 'dates' ? $text('from') : null,
            $containment === 'dates' ? $text('until') : null,
            $number('first_page', 1),
            $number('last_page', 1),
            $text('paper') === '' ? 'a4' : $text('paper'),
            $flag('landscape'),
            $text('title'),
            $text('remark'),
            $flag('long_names'),
            $flag('buildings'),
            $flag('end_columns'),
        );
    }

    /**
     * The options an export profile keeps (INT-EXP-025, ADR-0103 item 11), read from its form under
     * `file`: the format, the columns, a row limit and the display options, by the names of the
     * export form's fields; not what belongs to one export (dates, pages, title, remark). A profile
     * without them leaves the export form as it is.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, bool|int|string|null>
     */
    public static function profileOptions(array $input): array
    {
        if (! array_key_exists('file', $input)) {
            return [];
        }
        $valid = Validator::make($input, [
            'file' => ['array'],
            'file.format' => ['required', Rule::in(self::FORMATS)],
            'file.columns' => ['nullable', Rule::in(['shown', 'all'])],
            'file.rows' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'file.paper' => ['nullable', Rule::in(array_keys(PdfDocument::FORMATS))],
            'file.landscape' => ['boolean'],
            'file.long_names' => ['boolean'],
            'file.buildings' => ['boolean'],
            'file.end_columns' => ['boolean'],
        ])->validate();
        $file = is_array($valid['file'] ?? null) ? $valid['file'] : [];
        $rows = is_numeric($file['rows'] ?? null) ? (int) $file['rows'] : null;

        return [
            'format' => is_string($file['format'] ?? null) ? $file['format'] : self::PDF,
            'columns' => ($file['columns'] ?? null) === 'all' ? 'all' : 'shown',
            'containment' => $rows === null ? 'none' : 'rows',
            'rows' => $rows,
            'paper' => is_string($file['paper'] ?? null) ? $file['paper'] : 'a4',
            'landscape' => (bool) ($file['landscape'] ?? false),
            'long_names' => (bool) ($file['long_names'] ?? false),
            'buildings' => (bool) ($file['buildings'] ?? false),
            'end_columns' => (bool) ($file['end_columns'] ?? false),
        ];
    }

    /** @return array<string, mixed> the form this request was read from */
    public function toArray(): array
    {
        return [
            'format' => $this->format, 'columns' => $this->allColumns ? 'all' : 'shown', 'containment' => $this->containment,
            // Only the fields of the containment, so that the form reads again as it was given.
            'rows' => $this->containment === 'rows' ? $this->rows : null,
            'from' => $this->from, 'until' => $this->until,
            'first_page' => $this->containment === 'pages' ? $this->firstPage : null,
            'last_page' => $this->containment === 'pages' ? $this->lastPage : null,
            'paper' => $this->paper, 'landscape' => $this->landscape, 'title' => $this->title, 'remark' => $this->remark,
            'long_names' => $this->longNames, 'buildings' => $this->buildings, 'end_columns' => $this->endColumns,
        ];
    }

    /** Whether the file holds every column of the list, not only those shown (INT-EXP-012, INT-EXP-014). */
    public function everyColumn(): bool
    {
        return in_array($this->format, [Csv::STANDARD, Csv::SPREADSHEET], true) || ($this->format === self::XLSX && $this->allColumns);
    }

    public function extension(): string
    {
        return TableFiles::extension($this->format);
    }
}
