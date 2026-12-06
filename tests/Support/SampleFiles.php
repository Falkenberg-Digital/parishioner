<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use ZipArchive;

/**
 * Small files of every known type, written to temporary paths, for the upload tests (ADR-0053).
 * Each is built here, so no binary file lives in the repository.
 */
final class SampleFiles
{
    /** @var list<string> */
    private static array $paths = [];

    public static function pdf(string $body = '1 0 obj << /Type /Catalog >> endobj'): string
    {
        return self::write("%PDF-1.4\n{$body}\n%%EOF\n");
    }

    /**
     * @param  positive-int  $width
     * @param  positive-int  $height
     */
    public static function image(string $type, int $width = 2, int $height = 2): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        match ($type) {
            'png' => imagepng($image),
            'webp' => imagewebp($image),
            default => imagejpeg($image),
        };

        return self::write((string) ob_get_clean());
    }

    /**
     * An Office Open XML file of the kind (`word`, `xl`, `ppt`) with further entries.
     *
     * @param  array<string, string>  $extra
     */
    public static function office(string $kind = 'word', array $extra = []): string
    {
        $main = ['word' => 'word/document.xml', 'xl' => 'xl/workbook.xml', 'ppt' => 'ppt/presentation.xml'][$kind];

        return self::zip(['[Content_Types].xml' => '<Types/>', '_rels/.rels' => '<Relationships/>', $main => '<x/>', ...$extra]);
    }

    /**
     * An OpenDocument file of the kind (`text`, `spreadsheet`, `presentation`) with further entries.
     *
     * @param  array<string, string>  $extra
     */
    public static function openDocument(string $kind = 'text', array $extra = []): string
    {
        return self::zip(['mimetype' => "application/vnd.oasis.opendocument.{$kind}", 'content.xml' => '<x/>', ...$extra]);
    }

    public static function text(string $content): string
    {
        return self::write($content);
    }

    /** Removes every file written so far. */
    public static function clean(): void
    {
        foreach (self::$paths as $path) {
            @unlink($path);
        }
        self::$paths = [];
    }

    /**
     * An archive of the entries, in their order.
     *
     * @param  array<string, string>  $entries
     */
    public static function zip(array $entries): string
    {
        $path = self::path();
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
            if ($name === 'mimetype') {
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
        }
        $zip->close();

        return $path;
    }

    private static function write(string $content): string
    {
        $path = self::path();
        file_put_contents($path, $content);

        return $path;
    }

    private static function path(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        if ($path === false) {
            throw new RuntimeException('No temporary file.');
        }
        self::$paths[] = $path;

        return $path;
    }
}
