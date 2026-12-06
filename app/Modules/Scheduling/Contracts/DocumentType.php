<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * A type of file the system recognises from its content (NFR-SEC-029, ADR-0053 item 2). A tenant
 * permits a subset of them.
 */
enum DocumentType: string
{
    case Pdf = 'pdf';
    case Jpeg = 'jpeg';
    case Png = 'png';
    case Webp = 'webp';
    case Word = 'docx';
    case Excel = 'xlsx';
    case PowerPoint = 'pptx';
    case Text = 'odt';
    case Spreadsheet = 'ods';
    case Presentation = 'odp';

    /** The media type a download is served with. */
    public function mediaType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Jpeg => 'image/jpeg',
            self::Png => 'image/png',
            self::Webp => 'image/webp',
            self::Word => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            self::Excel => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::PowerPoint => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            self::Text => 'application/vnd.oasis.opendocument.text',
            self::Spreadsheet => 'application/vnd.oasis.opendocument.spreadsheet',
            self::Presentation => 'application/vnd.oasis.opendocument.presentation',
        };
    }

    /** The file name extension that matches the type, without the dot. */
    public function extension(): string
    {
        return $this === self::Jpeg ? 'jpg' : $this->value;
    }

    public function isImage(): bool
    {
        return in_array($this, [self::Jpeg, self::Png, self::Webp], true);
    }
}
