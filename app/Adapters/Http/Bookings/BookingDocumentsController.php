<?php

declare(strict_types=1);

namespace App\Adapters\Http\Bookings;

use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Scheduling\Contracts\BookingDocument;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\UploadProblem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The documents of a booking (FR-EVT-022, ADR-0053): adding, changing, replacing and removing a
 * file for those who may edit the booking, and downloading it for everyone who sees the booking.
 * The Scheduling module checks every file and every right.
 */
final readonly class BookingDocumentsController
{
    public function __construct(
        private Bookings $bookings,
        private BookingDocuments $documents,
        private Permissions $permissions,
    ) {}

    public function store(Request $request, int $booking): RedirectResponse
    {
        $this->visible($booking, self::account($request));
        $input = Validator::make($request->all(), [
            'file' => ['required', 'file'],
            'audience' => ['required', Rule::enum(DocumentAudience::class)],
            'label' => ['nullable', 'string'],
        ])->validate();
        $file = self::file($input['file'] ?? null);
        $result = $this->documents->add($booking, (string) $file->getRealPath(), $file->getClientOriginalName(), DocumentAudience::from(self::text($input['audience'] ?? null)), self::text($input['label'] ?? null), self::account($request));
        if ($result instanceof UploadProblem) {
            $this->refuse($result);
        }

        return $this->done($booking, 'documents.added');
    }

    public function update(Request $request, int $booking, int $document): RedirectResponse
    {
        $this->document($booking, $document, self::account($request));
        $input = Validator::make($request->all(), [
            'audience' => ['required', Rule::enum(DocumentAudience::class)],
            'label' => ['nullable', 'string'],
        ])->validate();
        $problem = $this->documents->change($booking, $document, DocumentAudience::from(self::text($input['audience'] ?? null)), self::text($input['label'] ?? null), self::account($request));
        if ($problem !== null) {
            $this->refuse($problem);
        }

        return $this->done($booking, 'documents.changed');
    }

    public function replace(Request $request, int $booking, int $document): RedirectResponse
    {
        $this->document($booking, $document, self::account($request));
        $input = Validator::make($request->all(), ['file' => ['required', 'file']])->validate();
        $file = self::file($input['file'] ?? null);
        $problem = $this->documents->replace($booking, $document, (string) $file->getRealPath(), $file->getClientOriginalName(), self::account($request));
        if ($problem !== null) {
            $this->refuse($problem);
        }

        return $this->done($booking, 'documents.replaced');
    }

    public function destroy(Request $request, int $booking, int $document): RedirectResponse
    {
        $this->document($booking, $document, self::account($request));
        $problem = $this->documents->remove($booking, $document, self::account($request));
        if ($problem !== null) {
            $this->refuse($problem);
        }

        return $this->done($booking, 'documents.removed');
    }

    /**
     * The stored file with its verified type, never rendered by the browser on this origin
     * (NFR-SEC-032, ADR-0053 item 6).
     */
    public function download(Request $request, int $booking, int $document): Response
    {
        $record = $this->document($booking, $document, self::account($request));

        return new Response($this->documents->content($record), 200, [
            'Content-Type' => $record->type->mediaType(),
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $record->fileName, self::asciiName($record)),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** A document of a booking the account sees (ADR-0051 item 3); otherwise not found. */
    private function document(int $booking, int $document, int $account): BookingDocument
    {
        $this->visible($booking, $account);

        return $this->documents->find($booking, $document) ?? throw new NotFoundHttpException;
    }

    private function visible(int $id, int $account): void
    {
        $booking = $this->bookings->find($id);
        if ($booking === null || ($booking->deletedAt !== null && $booking->deletedBy !== $account && ! $this->permissions->allows($account, Permission::AdministerTenant))) {
            throw new NotFoundHttpException;
        }
    }

    /** A refusal on the field it concerns, with the limit or the permitted types it names (NFR-SEC-029, NFR-SEC-030). */
    private function refuse(UploadProblem $problem): never
    {
        if ($problem === UploadProblem::NotPermitted) {
            throw new AccessDeniedHttpException;
        }
        $limits = $this->documents->limits();
        $field = $problem === UploadProblem::LabelTooLong ? 'label' : 'file';

        throw ValidationException::withMessages([$field => __($problem->message(), [
            'types' => implode(', ', array_map(static fn (DocumentType $type): string => strtoupper($type->extension()), $limits->types)),
            'file' => (string) $limits->fileMegabytes,
            'tenant' => (string) $limits->tenantMegabytes,
            'max' => (string) BookingDocuments::LABEL_LENGTH,
        ])]);
    }

    private function done(int $booking, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('bookings.show', $booking);
    }

    /** The file name in plain ASCII for older clients; the full name travels as `filename*`. */
    private static function asciiName(BookingDocument $document): string
    {
        $ascii = (string) preg_replace('/[^A-Za-z0-9._ -]+/', '_', $document->fileName);

        return trim($ascii, ' .') === '' ? 'document.'.$document->type->extension() : $ascii;
    }

    private static function file(mixed $file): UploadedFile
    {
        return $file instanceof UploadedFile ? $file : throw ValidationException::withMessages(['file' => __('documents.problem.unreadable')]);
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
