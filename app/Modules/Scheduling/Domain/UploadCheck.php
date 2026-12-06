<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

use ZipArchive;

/**
 * The check every uploaded file passes before it is stored (NFR-SEC-029, NFR-SEC-031, ADR-0053
 * items 2 and 4). It knows the types by their media type as the content shows it, and refuses
 * content it cannot read and active content. It is not a virus scanner. The type keys repeat those
 * of the DocumentType contract, which a test holds equal.
 */
final class UploadCheck
{
    /** The name stored with every document that passed. */
    public const string CHECKER = 'active-content-check-1';

    /** Media type as the content shows it => type key. */
    public const array TYPES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpeg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.oasis.opendocument.text' => 'odt',
        'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
        'application/vnd.oasis.opendocument.presentation' => 'odp',
    ];

    /** The most pixels an image may have, so that decoding it stays within memory. */
    public const int PIXELS = 25_000_000;

    /** The most an archive may unpack to. */
    public const int UNPACKED_BYTES = 268_435_456;

    /** PDF names that start script, programs, attachments or interactive forms. */
    private const string PDF_ACTIVE = '~/(?:JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA)(?![A-Za-z0-9])~';

    /** Archive entries that hold macros, controls or embedded objects (Office Open XML and OpenDocument). */
    private const string ARCHIVE_ACTIVE = '~(?:^|/)(?:vbaProject\.bin|activeX/|embeddings/)|^(?:Basic|Scripts|Object \d+)/~i';

    private const array IMAGES = ['jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP];

    /** The type key of a media type, or null when the system does not know it. */
    public static function type(string $mediaType): ?string
    {
        return self::TYPES[$mediaType] ?? null;
    }

    /** Why the file at the path, of the type, is refused (`unreadable`, `active_content`), or null. */
    public static function refusal(string $type, string $path): ?string
    {
        return match ($type) {
            'pdf' => self::pdf($path),
            'jpeg', 'png', 'webp' => self::image($type, $path),
            default => self::archive($path),
        };
    }

    private static function pdf(string $path): ?string
    {
        $content = (string) @file_get_contents($path);
        if (! str_starts_with($content, '%PDF-')) {
            return 'unreadable';
        }
        // A name may spell a letter as #xx (`/Java#53cript`); read every such escape as written out.
        $names = rawurldecode(str_replace('#', '%', $content));

        return preg_match(self::PDF_ACTIVE, $names) === 1 ? 'active_content' : null;
    }

    private static function image(string $type, string $path): ?string
    {
        $size = @getimagesize($path);
        if ($size === false || $size[2] !== self::IMAGES[$type] || $size[0] * $size[1] > self::PIXELS) {
            return 'unreadable';
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));

        return $image === false ? 'unreadable' : null;
    }

    private static function archive(string $path): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return 'unreadable';
        }
        $unpacked = 0;
        $refusal = null;
        for ($index = 0; ($entry = $zip->statIndex($index)) !== false; $index++) {
            $unpacked += $entry['size'];
            if (preg_match(self::ARCHIVE_ACTIVE, $entry['name']) === 1) {
                $refusal = 'active_content';
            }
        }

        return $unpacked > self::UNPACKED_BYTES ? 'unreadable' : $refusal;
    }
}
