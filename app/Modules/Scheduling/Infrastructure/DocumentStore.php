<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\BookingDocument;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\UploadLimits;
use App\Modules\Scheduling\Contracts\UploadProblem;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Domain\UploadCheck;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use finfo;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;
use Throwable;

/**
 * The documents of bookings (ADR-0053) on the tenant's local disk, which points at the tenant's own
 * folder outside the document root. A file is checked and measured against the tenant's limits
 * before anything is stored; the row and the booking's audit fields change in one transaction.
 */
final readonly class DocumentStore implements BookingDocuments
{
    private const string FORMAT = 'Y-m-d H:i:s';

    private const string FOLDER = 'documents/';

    private const string TYPES = 'uploads.types';

    private const string FILE_MEGABYTES = 'uploads.file_megabytes';

    private const string TENANT_MEGABYTES = 'uploads.tenant_megabytes';

    public function __construct(
        private DatabaseManager $databases,
        private Factory $disks,
        private Clock $clock,
        private AuditTrail $audit,
        private Bookings $bookings,
        private TenantSettings $settings,
        private ChangeEvents $events,
    ) {}

    public function of(int $booking): array
    {
        $rows = $this->db()->table('booking_documents')->where('booking_id', $booking)->orderBy('id')->get()->all();

        return array_values(array_map(fn (object $row): BookingDocument => $this->hydrate(get_object_vars($row)), $rows));
    }

    public function ofEach(array $bookings): array
    {
        $documents = [];
        foreach (array_chunk(array_values(array_unique($bookings)), 1000) as $chunk) {
            foreach ($this->db()->table('booking_documents')->whereIn('booking_id', $chunk)->orderBy('id')->get() as $row) {
                $document = $this->hydrate(get_object_vars($row));
                $documents[$document->booking][] = $document;
            }
        }

        return $documents;
    }

    public function find(int $booking, int $document): ?BookingDocument
    {
        $row = $this->db()->table('booking_documents')->where('booking_id', $booking)->where('id', $document)->first();

        return $row === null ? null : $this->hydrate(get_object_vars($row));
    }

    public function add(int $booking, string $path, string $fileName, DocumentAudience $audience, string $label, int $account): int|UploadProblem
    {
        $record = $this->editable($booking, $account);
        $title = BookingRules::line($label, self::LABEL_LENGTH);
        if ($record === null) {
            return UploadProblem::NotPermitted;
        }
        if ($title === false) {
            return UploadProblem::LabelTooLong;
        }
        $file = $this->checked($record, $path, 0);
        if ($file instanceof UploadProblem) {
            return $file;
        }
        $name = self::fileName($fileName, $file['type']);
        $stored = $this->store($path);

        return $this->stored($stored, fn (): int => $this->db()->transaction(function () use ($record, $file, $name, $stored, $audience, $title, $account): int {
            $id = $this->db()->table('booking_documents')->insertGetId([
                'booking_id' => $record->id,
                'audience' => $audience->value,
                'label' => $title,
                'file_name' => $name,
                'stored_name' => $stored,
                ...$this->columns($file, $account),
            ]);
            $this->touch($record->id, $account);
            $this->audit->record('bookings.document-added', 'booking', $record->id, null, ['document' => $id, 'title' => $title ?? $name, 'audience' => $audience->value, 'type' => $file['type']->value]);
            $this->events->record($record->id, BookingChangeKind::Documents, ['document' => [null, ['id' => $id, 'file' => $name, 'label' => $title, 'audience' => $audience->value]]], $account);

            return $id;
        }));
    }

    public function replace(int $booking, int $document, string $path, string $fileName, int $account): ?UploadProblem
    {
        $current = $this->existing($booking, $document);
        $record = $this->editable($booking, $account);
        if ($record === null) {
            return UploadProblem::NotPermitted;
        }
        $file = $this->checked($record, $path, $current->bytes);
        if ($file instanceof UploadProblem) {
            return $file;
        }
        $name = self::fileName($fileName, $file['type']);
        $previous = $this->storedName($document);
        $stored = $this->store($path);
        $this->stored($stored, fn (): bool => $this->db()->transaction(function () use ($current, $file, $name, $stored, $account): bool {
            $this->db()->table('booking_documents')->where('id', $current->id)->update([
                'file_name' => $name,
                'stored_name' => $stored,
                ...$this->columns($file, $account),
            ]);
            $this->touch($current->booking, $account);
            $this->audit->record('bookings.document-replaced', 'booking', $current->booking, ['document' => $current->id, 'file' => $current->fileName], ['document' => $current->id, 'file' => $name]);
            $this->events->record($current->booking, BookingChangeKind::Documents, ['document' => [['id' => $current->id, 'file' => $current->fileName], ['id' => $current->id, 'file' => $name]]], $account);

            return true;
        }));
        $this->disk()->delete(self::FOLDER.$previous);

        return null;
    }

    public function change(int $booking, int $document, DocumentAudience $audience, string $label, int $account): ?UploadProblem
    {
        $current = $this->existing($booking, $document);
        if ($this->editable($booking, $account) === null) {
            return UploadProblem::NotPermitted;
        }
        $title = BookingRules::line($label, self::LABEL_LENGTH);
        if ($title === false) {
            return UploadProblem::LabelTooLong;
        }
        if ($title === $current->label && $audience === $current->audience) {
            return null;
        }
        $this->db()->transaction(function () use ($current, $audience, $title, $account): void {
            $this->db()->table('booking_documents')->where('id', $current->id)->update(['audience' => $audience->value, 'label' => $title]);
            $this->touch($current->booking, $account);
            $this->audit->record(
                'bookings.document-changed',
                'booking',
                $current->booking,
                ['document' => $current->id, 'label' => $current->label, 'audience' => $current->audience->value],
                ['document' => $current->id, 'label' => $title, 'audience' => $audience->value],
            );
            $this->events->record($current->booking, BookingChangeKind::Documents, ['document' => [
                ['id' => $current->id, 'label' => $current->label, 'audience' => $current->audience->value],
                ['id' => $current->id, 'label' => $title, 'audience' => $audience->value],
            ]], $account);
        });

        return null;
    }

    public function remove(int $booking, int $document, int $account): ?UploadProblem
    {
        $current = $this->existing($booking, $document);
        if ($this->editable($booking, $account) === null) {
            return UploadProblem::NotPermitted;
        }
        $stored = $this->storedName($document);
        $this->db()->transaction(function () use ($current, $account): void {
            $this->db()->table('booking_documents')->where('id', $current->id)->delete();
            $this->touch($current->booking, $account);
            $this->audit->record('bookings.document-removed', 'booking', $current->booking, ['document' => $current->id, 'title' => $current->title()]);
            $this->events->record($current->booking, BookingChangeKind::Documents, ['document' => [['id' => $current->id, 'file' => $current->fileName, 'label' => $current->label, 'audience' => $current->audience->value], null]], $account);
        });
        $this->disk()->delete(self::FOLDER.$stored);

        return null;
    }

    public function content(BookingDocument $document): string
    {
        return $this->disk()->get(self::FOLDER.$this->storedName($document->id)) ?? throw new InvalidArgumentException("The file of document {$document->id} is missing.");
    }

    public function limits(): UploadLimits
    {
        $values = $this->settings->many([self::TYPES, self::FILE_MEGABYTES, self::TENANT_MEGABYTES]);
        $types = $values[self::TYPES];

        return new UploadLimits(
            $types === null ? DocumentType::cases() : array_values(array_filter(array_map(DocumentType::tryFrom(...), explode(',', $types)))),
            self::number($values[self::FILE_MEGABYTES], self::FILE_MEGABYTES_DEFAULT),
            self::number($values[self::TENANT_MEGABYTES], self::TENANT_MEGABYTES_DEFAULT),
        );
    }

    public function setLimits(UploadLimits $limits): bool
    {
        if ($limits->types === []
            || $limits->fileMegabytes < self::FILE_MEGABYTES_MIN || $limits->fileMegabytes > self::FILE_MEGABYTES_MAX
            || $limits->tenantMegabytes < self::TENANT_MEGABYTES_MIN || $limits->tenantMegabytes > self::TENANT_MEGABYTES_MAX) {
            return false;
        }
        $types = array_map(static fn (DocumentType $type): string => $type->value, array_filter(DocumentType::cases(), static fn (DocumentType $type): bool => in_array($type, $limits->types, true)));
        $this->settings->putMany([
            self::TYPES => implode(',', $types),
            self::FILE_MEGABYTES => (string) $limits->fileMegabytes,
            self::TENANT_MEGABYTES => (string) $limits->tenantMegabytes,
        ]);

        return true;
    }

    public function inspect(string $path): DocumentType|UploadProblem
    {
        $limits = $this->limits();
        $mediaType = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $type = DocumentType::tryFrom(UploadCheck::type(is_string($mediaType) ? $mediaType : '') ?? '');
        if ((int) @filesize($path) > $limits->fileBytes()) {
            return UploadProblem::TooLarge;
        }
        if ($type === null || ! in_array($type, $limits->types, true)) {
            return UploadProblem::TypeNotAllowed;
        }
        $refusal = UploadCheck::refusal($type->value, $path);

        return $refusal === null ? $type : UploadProblem::from($refusal);
    }

    public function usedBytes(): int
    {
        return (int) $this->db()->table('booking_documents')->sum('bytes');
    }

    /** The booking, if the account may edit it; null when it may not (ADR-0053 item 1). */
    private function editable(int $booking, int $account): ?Booking
    {
        $record = $this->bookings->find($booking) ?? throw new InvalidArgumentException("No booking {$booking}.");

        return $this->bookings->access($record, $account)->edit ? $record : null;
    }

    /**
     * The file's type, size and checksum, or why it is refused: the size against both limits, the
     * type against the tenant's list, then the content check (ADR-0053 items 2 to 4). A refusal by
     * the check is audited.
     *
     * @param  int  $freed  bytes that a replaced file gives back
     * @return array{type: DocumentType, bytes: int, checksum: string}|UploadProblem
     */
    private function checked(Booking $booking, string $path, int $freed): array|UploadProblem
    {
        $limits = $this->limits();
        $bytes = (int) @filesize($path);
        $mediaType = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $type = DocumentType::tryFrom(UploadCheck::type(is_string($mediaType) ? $mediaType : '') ?? '');
        if ($bytes > $limits->fileBytes()) {
            return UploadProblem::TooLarge;
        }
        if ($this->usedBytes() - $freed + $bytes > $limits->tenantBytes()) {
            return UploadProblem::QuotaReached;
        }
        if ($type === null || ! in_array($type, $limits->types, true)) {
            return UploadProblem::TypeNotAllowed;
        }
        $refusal = UploadCheck::refusal($type->value, $path);
        if ($refusal !== null) {
            $this->audit->record('bookings.document-refused', 'booking', $booking->id, null, ['type' => $type->value, 'reason' => $refusal]);

            return UploadProblem::from($refusal);
        }

        return ['type' => $type, 'bytes' => $bytes, 'checksum' => (string) hash_file('sha256', $path)];
    }

    /**
     * @param  array{type: DocumentType, bytes: int, checksum: string}  $file
     * @return array<string, mixed>
     */
    private function columns(array $file, int $account): array
    {
        $now = $this->now();

        return [
            'type' => $file['type']->value,
            'bytes' => $file['bytes'],
            'checksum' => $file['checksum'],
            'checked_by' => UploadCheck::CHECKER,
            'checked_at' => $now,
            'uploaded_by' => $account,
            'uploaded_at' => $now,
        ];
    }

    /** Copies the file under a new random name and returns the name. */
    private function store(string $path): string
    {
        $name = bin2hex(random_bytes(16));
        $stream = fopen($path, 'rb');
        if ($stream === false || ! $this->disk()->writeStream(self::FOLDER.$name, $stream)) {
            throw new InvalidArgumentException('The upload could not be stored.');
        }
        if (is_resource($stream)) {
            fclose($stream);
        }

        return $name;
    }

    /**
     * Runs the write of a stored file's row; when it fails, the file goes again.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function stored(string $name, callable $write): mixed
    {
        try {
            return $write();
        } catch (Throwable $failure) {
            $this->disk()->delete(self::FOLDER.$name);

            throw $failure;
        }
    }

    private function touch(int $booking, int $account): void
    {
        $this->db()->table('bookings')->where('id', $booking)->update(['last_changed_by' => $account, 'last_changed_at' => $this->now()]);
    }

    private function storedName(int $document): string
    {
        $name = $this->db()->table('booking_documents')->where('id', $document)->value('stored_name');

        return is_string($name) ? $name : throw new InvalidArgumentException("No document {$document}.");
    }

    private function existing(int $booking, int $document): BookingDocument
    {
        return $this->find($booking, $document) ?? throw new InvalidArgumentException("No document {$document} on booking {$booking}.");
    }

    /**
     * The uploader's file name as data: no folders, no control characters, at most 255 characters;
     * an empty name becomes `document` with the type's extension (NFR-SEC-032 criterion 3).
     */
    private static function fileName(string $given, DocumentType $type): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(str_replace('\\', '/', $given))));

        return $name === '' || $name === '.' || $name === '..' ? 'document.'.$type->extension() : mb_substr($name, 0, self::FILE_NAME_LENGTH);
    }

    /** @param array<mixed> $row */
    private function hydrate(array $row): BookingDocument
    {
        return new BookingDocument(
            self::int($row['id']),
            self::int($row['booking_id']),
            DocumentAudience::from(self::text($row['audience'])),
            is_string($row['label']) ? $row['label'] : null,
            self::text($row['file_name']),
            DocumentType::from(self::text($row['type'])),
            self::int($row['bytes']),
            self::text($row['checksum']),
            self::text($row['checked_by']),
            self::instant($row['checked_at']),
            self::int($row['uploaded_by']),
            self::instant($row['uploaded_at']),
        );
    }

    private function disk(): Filesystem
    {
        return $this->disks->disk('local');
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    private static function instant(mixed $value): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat(self::FORMAT, self::text($value), new DateTimeZone('UTC'));

        return $instant === false ? throw new InvalidArgumentException('A stored time is not readable.') : $instant;
    }

    private static function number(?string $value, int $default): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
