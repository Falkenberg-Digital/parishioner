<?php

declare(strict_types=1);

namespace App\Adapters\Http;

use App\Platform\Export\Csv;
use App\Platform\Export\ExportFormat;
use App\Platform\Export\ExportTable;
use App\Platform\Export\Pdf\PdfDocument;
use App\Platform\Export\Pdf\PdfTable;
use App\Platform\Export\Pdf\TrueTypeFont;
use App\Platform\Export\Xlsx;
use App\Platform\Localisation\Regional;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Writes a table into a temporary file in one of the export formats (ADR-0103 items 2 and 3), in the
 * reader's language and the tenant's time zone, and answers a request with it. Lists, calendar
 * periods and absences share it.
 */
final readonly class TableFiles
{
    public const string PDF = 'pdf';

    public const string XLSX = 'xlsx';

    public const array FORMATS = [self::PDF, Csv::STANDARD, Csv::SPREADSHEET, self::XLSX];

    public function __construct(private Regional $regional) {}

    /**
     * @param  list<int>  $weights  the share of each column of a PDF: 1 narrow, 2 medium, 3 wide
     * @param  ?int  $groupColumn  the column whose instant groups the rows of a PDF by month and week
     * @return array{string, string, int} the path of the file, its content type and the rows written
     */
    public function write(ExportTable $table, string $format, string $paper = 'a4', bool $landscape = false, string $remark = '', array $weights = [], ?int $groupColumn = null): array
    {
        $path = tempnam(sys_get_temp_dir(), 'export');
        if ($path === false) {
            throw new RuntimeException('No temporary file for an export.');
        }
        $zone = $this->regional->current()->timeZone;
        if ($format === self::XLSX) {
            return [$path, Xlsx::CONTENT_TYPE, Xlsx::write($path, $table, $zone)];
        }
        $cells = new ExportFormat(app()->getLocale(), $zone);
        if ($format === self::PDF) {
            $document = new PdfDocument($paper, $landscape, self::font('DejaVuSans'), self::font('DejaVuSans-Bold'), $table->title);
            $rows = (new PdfTable(
                $document,
                $cells,
                $weights === [] ? array_fill(0, count($table->headings), 2) : $weights,
                $groupColumn,
                static fn (int $page): string => self::word('exports.pdf.page', ['page' => $page]),
                static fn (int $week, int $year): string => self::word('lists.separator.week', ['week' => $week, 'year' => $year]),
                static fn (array $columns): string => self::word('exports.note.columns_left_out', ['columns' => implode(', ', $columns)]),
            ))->write($table, $remark);
            file_put_contents($path, $document->output());

            return [$path, 'application/pdf', $rows];
        }
        $out = fopen($path, 'wb');
        if ($out === false) {
            throw new RuntimeException('The export could not be written.');
        }
        $spreadsheet = $format === Csv::SPREADSHEET;
        $rows = Csv::write($out, $table, $cells, $spreadsheet);
        fclose($out);

        return [$path, Csv::contentType($spreadsheet), $rows];
    }

    /** The file name's extension of a format. */
    public static function extension(string $format): string
    {
        return match ($format) {
            self::PDF => 'pdf',
            self::XLSX => 'xlsx',
            default => 'csv',
        };
    }

    /** Answers with a written file as a download that no cache keeps, and removes it once sent. */
    public static function download(string $path, string $name, string $contentType): BinaryFileResponse
    {
        $response = new BinaryFileResponse($path, 200, [
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
        ], false, null, false, false);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response->setContentDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name)->deleteFileAfterSend();
    }

    /** A font of the PDF files, shipped with the application under its own licence. */
    public static function font(string $name): TrueTypeFont
    {
        return TrueTypeFont::file(resource_path('fonts/'.$name.'.ttf'));
    }

    /** @param  array<string, int|string>  $replace */
    public static function word(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
