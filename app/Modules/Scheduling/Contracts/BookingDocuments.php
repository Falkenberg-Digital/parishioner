<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The documents of the current tenant's bookings (FR-EVT-022, NFR-SEC-029 to NFR-SEC-033,
 * ADR-0053). A file is checked before it is stored and is stored under a random name; the given
 * file name is kept as data only. Every change is made in the name of an account that may edit the
 * booking, and is audited. A method that names a booking or a document that does not exist throws
 * InvalidArgumentException.
 */
interface BookingDocuments
{
    public const int LABEL_LENGTH = 200;

    public const int FILE_NAME_LENGTH = 255;

    public const int FILE_MEGABYTES_MIN = 1;

    public const int FILE_MEGABYTES_MAX = 20;

    public const int FILE_MEGABYTES_DEFAULT = 10;

    public const int TENANT_MEGABYTES_MIN = 100;

    public const int TENANT_MEGABYTES_MAX = 51_200;

    public const int TENANT_MEGABYTES_DEFAULT = 2_048;

    /** @return list<BookingDocument> the booking's documents, in the order they were added */
    public function of(int $booking): array;

    /**
     * The documents of several bookings in one read, by booking; a booking without any is left out.
     *
     * @param  list<int>  $bookings
     * @return array<int, list<BookingDocument>>
     */
    public function ofEach(array $bookings): array;

    public function find(int $booking, int $document): ?BookingDocument;

    /** Attaches the file at the path; the path is read, never kept. */
    public function add(int $booking, string $path, string $fileName, DocumentAudience $audience, string $label, int $account): int|UploadProblem;

    /** Puts the file at the path in place of the document's file; label and audience stay. */
    public function replace(int $booking, int $document, string $path, string $fileName, int $account): ?UploadProblem;

    public function change(int $booking, int $document, DocumentAudience $audience, string $label, int $account): ?UploadProblem;

    public function remove(int $booking, int $document, int $account): ?UploadProblem;

    /** The stored content of a document. */
    public function content(BookingDocument $document): string;

    public function limits(): UploadLimits;

    /** Sets the tenant's limits; values outside the ranges above are refused with false. */
    public function setLimits(UploadLimits $limits): bool;

    /**
     * The type of the file at the path by its content, after the checks every upload passes: the
     * tenant's largest file, its permitted types and the content check (ADR-0053 items 2 to 4). Used
     * for files that are not documents of a booking, such as the files of news posts (ADR-0099
     * item 9); the tenant's total is not counted.
     */
    public function inspect(string $path): DocumentType|UploadProblem;

    /** The bytes the tenant's documents take. */
    public function usedBytes(): int;
}
