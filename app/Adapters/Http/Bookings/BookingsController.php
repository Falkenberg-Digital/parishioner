<?php

declare(strict_types=1);

namespace App\Adapters\Http\Bookings;

use App\Adapters\Http\Absences\AbsentPersons;
use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\ResourceNames;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\Scheduling\Contracts\ApprovalGroup;
use App\Modules\Scheduling\Contracts\ApprovalRecord;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAccess;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\BookingDocument;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\ConflictRecord;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Modules\Scheduling\Contracts\Series;
use App\Modules\Scheduling\Contracts\SeriesChange;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Modules\Scheduling\Contracts\WebPublicationState;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Zones;
use DateTimeImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The booking record's pages for every signed-in account (FR-EVT-001 to FR-EVT-039, ADR-0050 to
 * ADR-0052): the form to create and to edit, the detail view and deleting an erroneous
 * entry. The Scheduling module checks every right again.
 */
final readonly class BookingsController
{
    /** The paper sizes the print view fits a booking on (INT-EXP-017 criterion 3). */
    public const array PAPERS = ['a4', 'a5', 'letter'];

    /** The fields of the booking page its print view shows (FR-EVT-041 criterion 1, INT-EXP-017 criterion 1). */
    private const array PRINTED = [
        'id', 'kind', 'title', 'shortTitle', 'topic', 'description', 'start', 'end', 'status', 'rentalStatus', 'renter', 'externalPartyName',
        'blockReason', 'blockNote', 'parishes', 'equipment', 'contributors', 'publication', 'publicationAreas', 'printChannels', 'advertisingChannels',
    ];

    public function __construct(
        private Bookings $bookings,
        private Parishes $parishes,
        private ResourceNames $resources,
        private People $people,
        private Permissions $permissions,
        private Regional $regional,
        private Accounts $accounts,
        private BookingCatalogs $catalogs,
        private BookingDocuments $documents,
        private ConflictText $texts,
        private Approvals $approvals,
        private Series $series,
        private SeriesController $seriesPages,
        private CatalogNames $catalogNames,
        private BookingConflicts $conflicts,
        private AbsentPersons $absent,
        private WebPublication $publication,
        private NewsPosts $news,
        private OptionalModules $modules,
    ) {}

    public function create(Request $request): Response
    {
        if (! $this->bookings->mayCreate(self::account($request))) {
            throw new AccessDeniedHttpException;
        }

        return Inertia::render('bookings/BookingForm', ['booking' => null, 'slot' => self::slot($request)] + $this->choices(null, self::account($request)));
    }

    /**
     * The free slot of the day-by-resource view a new booking starts from (FR-CAL-054, ADR-0085
     * item 20): its start, its end and its room or piece of equipment, each only when well formed.
     * The form shows them as values the person can change.
     *
     * @return array{start: string, end: string, rooms: list<int>, equipment: list<int>}|null
     */
    private static function slot(Request $request): ?array
    {
        $value = static fn (string $key): string => is_string($request->query($key)) ? $request->query($key) : '';
        $time = static fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value($key)) === 1 ? $value($key) : '';
        $id = static fn (string $key): array => preg_match('/^[1-9]\d{0,9}$/', $value($key)) === 1 ? [(int) $value($key)] : [];
        $slot = ['start' => $time('start'), 'end' => $time('end'), 'rooms' => $id('room'), 'equipment' => $id('equipment')];

        return $slot['start'] === '' ? null : $slot;
    }

    public function store(Request $request): RedirectResponse
    {
        $account = self::account($request);
        if (! $this->bookings->mayCreate($account)) {
            throw new AccessDeniedHttpException;
        }
        $kind = Validator::make($request->all(), ['kind' => ['required', Rule::enum(BookingKind::class)]])->validate()['kind'];
        $draft = $this->draft($request, BookingKind::from(self::text($kind)));
        $id = $this->bookings->create($draft, $account);
        if ($id instanceof BookingProblems) {
            $this->refuse($id, $account);
        }
        $targets = count($draft->rooms) + count($draft->equipment);
        if ($draft->kind === BookingKind::BlockedPeriod && $targets > 1) {
            // One blocked period per target (ADR-0057 item 2).
            Inertia::flash('toast', ['type' => 'success', 'message' => __('bookings.blocked_created', ['count' => (string) $targets])]);

            return to_route('bookings.index');
        }
        $missed = $this->copyDocuments($request, $id, $account);
        $warnings = array_filter([
            $missed === [] ? null : __('bookings.duplicate.documents_missed', ['documents' => implode(', ', $missed)]),
            $this->absentWarning($id, $account),
            $this->approvalWarning($id),
        ], is_string(...));
        Inertia::flash('toast', $warnings === []
            ? ['type' => 'success', 'message' => __('bookings.created')]
            : ['type' => 'warning', 'message' => implode(' ', $warnings)]);

        return to_route('bookings.show', $id);
    }

    /**
     * The print view of a booking (ADR-0061, INT-EXP-017): the fields of the booking page the account
     * may read and the documents meant for outside, laid out to fit one page of the chosen paper.
     */
    public function print(Request $request, int $booking): Response
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        $paper = $request->query('paper');

        return Inertia::render('print/Booking', [
            // Public attributes only: no internal remark, contact or note, whoever prints (FR-EVT-041 criterion 1).
            'booking' => ['rooms' => $this->roomNames($record->rooms)] + self::printed($this->details($record, $this->bookings->access($record, $account))),
            'documents' => array_values(array_map(
                static fn (BookingDocument $document): string => $document->title(),
                array_filter($this->documents->of($record->id), static fn (BookingDocument $document): bool => $document->audience === DocumentAudience::External),
            )),
            'paper' => is_string($paper) && in_array($paper, self::PAPERS, true) ? $paper : self::PAPERS[0],
            'papers' => self::PAPERS,
        ]);
    }

    /**
     * The fields of the booking page that its print view shows.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private static function printed(array $details): array
    {
        $public = array_intersect_key($details, array_flip(self::PRINTED));
        foreach (['roles', 'services'] as $key) {
            $public[$key] = array_map(
                static fn (mixed $assignment): array => is_array($assignment) ? ['name' => $assignment['name'] ?? '', 'person' => $assignment['person'] ?? null] : [],
                is_array($details[$key] ?? null) ? $details[$key] : [],
            );
        }
        $public['organizer'] = is_array($details['organizer'] ?? null) ? ($details['organizer']['name'] ?? null) : null;

        return $public;
    }

    public function show(Request $request, int $booking): Response
    {
        $account = self::account($request);
        try {
            $record = $this->visible($booking, $account);
        } catch (NotFoundHttpException) {
            // Whoever may not read the booking learns only that, the same for a deleted booking and
            // one that never was (FR-CAL-058).
            throw new HttpResponseException(response()->view('errors.layout', ['status' => 404, 'title' => 'bookings.unavailable.title', 'text' => 'bookings.unavailable.text'], 404));
        }
        $access = $this->bookings->access($record, $account);
        $rooms = $this->roomCodes();
        $details = $this->details($record, $access);
        $organizer = is_array($details['organizer'] ?? null) && is_int($details['organizer']['id'] ?? null) ? $details['organizer']['id'] : null;

        return Inertia::render('bookings/Booking', [
            'booking' => $details,
            'documents' => array_map(fn (BookingDocument $document): array => [
                'id' => $document->id,
                'title' => $document->title(),
                'label' => $document->label,
                'fileName' => $document->fileName,
                'audience' => $document->audience->value,
                'type' => strtoupper($document->type->extension()),
                'bytes' => $document->bytes,
                'uploadedAt' => $document->uploadedAt->getTimestamp(),
                'uploadedBy' => $this->accountName($document->uploadedBy),
            ], $this->documents->of($record->id)),
            'uploads' => $access->edit ? $this->uploads() : null,
            'access' => self::access($access) + [
                'duplicate' => $record->deletedAt === null && in_array($record->kind, $this->bookings->creatableKinds($account), true),
                'series' => $record->series === null && $this->series->mayGenerate($record, $account),
            ],
            'series' => $record->series === null ? null : [
                'id' => $record->series,
                'position' => self::positions($this->bookings->all())[$record->id] ?? 'member',
                'date' => $record->seriesDate,
            ],
            // The booking's event post, and whether the account may write it (FR-PUB-034, FR-PUB-041).
            'eventPost' => [
                'id' => $this->news->eventPostOf($record->id),
                'may' => $record->deletedAt === null && $access->edit && $this->permissions->allows($account, Permission::ManageNews),
            ],
            'approvals' => $this->approvalsOf($record, $account),
            'conflicts' => $this->conflictsOf($record),
            'links' => [
                'resources' => [
                    ...array_map(static fn (int $id): array => ['kind' => ResourceKind::Room->value, 'id' => $id, 'label' => $rooms[$id] ?? ''], $record->rooms),
                    ...array_map(fn (int $id): array => ['kind' => ResourceKind::Equipment->value, 'id' => $id, 'label' => $this->equipmentNames()[$id] ?? ''], $record->equipment),
                ],
                'maintain' => $this->permissions->allows($account, Permission::MaintainResources),
                'organizerEmail' => $organizer === null ? null : $this->people->profile($organizer, $account)?->contact?->email,
            ],
            'back' => self::wayBack($request->query('from')),
        ]);
    }

    /**
     * The persons the form offers: who is not archived, and whoever the booking names already
     * (FR-DIR-005 criterion 2).
     *
     * @return list<array{id: int, name: string}>
     */
    private function selectablePeople(?Booking $booking): array
    {
        $named = $booking === null ? [] : array_values(array_filter([
            $booking->organizer,
            $booking->renter,
            $booking->registrationPerson,
            ...$booking->contributors,
            ...array_map(static fn (BookingAssignment $a): ?int => $a->person, [...$booking->roles, ...$booking->services]),
        ], is_int(...)));
        $people = $this->people->selectable($named);

        return array_map(static fn (int $id, PersonName $name): array => ['id' => $id, 'name' => $name->display()], array_keys($people), array_values($people));
    }

    /**
     * The result a booking was opened from, as its address (FR-LST-057 criterion 4, ADR-0080
     * item 8): a list, the search or the booking list of this application, and nothing else.
     */
    private static function wayBack(mixed $from): ?string
    {
        return is_string($from) && strlen($from) <= 2000 && preg_match('#^/(lists/\d+|search|search/advanced|bookings)(\?[^\s\\\\]*)?$#', $from) === 1 ? $from : null;
    }

    /**
     * Both approvals with whether the account may decide each, and the history that everyone who sees
     * the booking reads (FR-BKG-018 criterion 4, FR-BKG-023 criterion 2).
     *
     * @return array<string, mixed>
     */
    private function approvalsOf(Booking $booking, int $account): array
    {
        return [
            'groups' => array_map(fn (ApprovalGroup $group): array => [
                'group' => $group->value,
                'state' => ($group === ApprovalGroup::Rooms ? $booking->roomApproval : $booking->equipmentApproval)->value,
                'mayDecide' => $this->approvals->mayDecide($booking, $group, $account),
            ], ApprovalGroup::cases()),
            'history' => array_map(fn (ApprovalRecord $record): array => [
                'group' => $record->group->value,
                'state' => $record->state->value,
                'cause' => $record->cause->value,
                'changed' => $record->changed,
                'remark' => $record->remark,
                'refers' => $record->conflicts === [] ? null : trans_choice('bookings.approval.refers', count($record->conflicts), ['count' => count($record->conflicts)]),
                'by' => $record->account === null ? null : $this->accountName($record->account),
                'at' => $record->at->getTimestamp(),
            ], array_reverse($this->approvals->history($booking->id))),
            'remarkLength' => Approvals::REMARK_LENGTH,
        ];
    }

    /**
     * The conflicts of the booking with other bookings, open and resolved (FR-BKG-034 criterion 3,
     * FR-BKG-035): the resource, the time span and the other booking by its title, never a person of
     * the other booking (FR-BKG-034 criterion 4).
     *
     * @return list<array<string, mixed>>
     */
    private function conflictsOf(Booking $booking): array
    {
        $rooms = $this->roomCodes();

        return array_map(function (ConflictRecord $record) use ($booking, $rooms): array {
            $other = $this->bookings->find($record->against($booking->id));
            $resource = $record->resourceOf($booking->id);

            return [
                'id' => $record->id,
                'type' => $record->type->value,
                'resource' => $record->kind === ResourceKind::Room ? ($rooms[$resource] ?? '') : ($this->equipmentNames()[$resource] ?? ''),
                'other' => $other === null ? null : ['id' => $other->id, 'title' => $other->title],
                'from' => $record->from->getTimestamp(),
                'until' => $record->until->getTimestamp(),
                'detectedAt' => $record->detectedAt->getTimestamp(),
                'detectedBy' => $this->accountName($record->detectedBy),
                'resolvedAt' => $record->resolvedAt?->getTimestamp(),
                'resolvedBy' => $record->resolvedBy === null ? null : $this->accountName($record->resolvedBy),
                'resolution' => $record->resolution?->value,
                'through' => $record->resolvedThrough === null ? null : ($record->resolvedThrough === $booking->id ? 'this' : 'other'),
            ];
        }, $this->conflicts->of($booking->id));
    }

    /**
     * What the upload form offers and states: the permitted types, the largest file and the
     * audiences (NFR-SEC-029, NFR-SEC-030, ADR-0053).
     *
     * @return array<string, mixed>
     */
    private function uploads(): array
    {
        $limits = $this->documents->limits();

        return [
            'types' => array_map(static fn (DocumentType $type): string => strtoupper($type->extension()), $limits->types),
            'accept' => implode(',', array_map(static fn (DocumentType $type): string => $type->mediaType(), $limits->types)),
            'fileMegabytes' => $limits->fileMegabytes,
            'labelLength' => BookingDocuments::LABEL_LENGTH,
            'audiences' => array_map(static fn (DocumentAudience $audience): string => $audience->value, DocumentAudience::cases()),
        ];
    }

    public function edit(Request $request, int $booking): Response
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        if (! $this->bookings->access($record, $account)->edit) {
            throw new AccessDeniedHttpException;
        }

        return Inertia::render('bookings/BookingForm', ['booking' => $this->formValues($record, true), 'inSeries' => $record->series !== null] + $this->choices($record, $account));
    }

    /**
     * The form to create a duplicate, filled from the source, for an account that may create its kind
     * without the right to edit it (FR-SER-001 to FR-SER-005, ADR-0058 items 1 and 2).
     */
    public function duplicate(Request $request, int $booking): Response
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        if ($record->deletedAt !== null || ! in_array($record->kind, $this->bookings->creatableKinds($account), true)) {
            throw new AccessDeniedHttpException;
        }
        $internal = $this->bookings->access($record, $account)->internal;

        return Inertia::render('bookings/BookingForm', [
            'booking' => $this->formValues($record, $internal),
            'duplicate' => [
                'source' => $record->id,
                'documents' => array_map(static fn (BookingDocument $document): array => ['id' => $document->id, 'title' => $document->title()], $this->documents->of($record->id)),
            ],
        ] + $this->choices(null, $account));
    }

    /**
     * A booking's values as the form takes them; the internal remarks and the renter's contact only
     * for an account that reads them (ADR-0051 item 5).
     *
     * @return array<string, mixed>
     */
    private function formValues(Booking $record, bool $internal): array
    {
        $zone = $this->regional->current()->timeZone;

        return [
            'id' => $record->id,
            'kind' => $record->kind->value,
            'title' => $record->title,
            'short_title' => $record->shortTitle ?? '',
            'topic' => $record->topic ?? '',
            'description' => $record->description ?? '',
            'internal_remarks' => $internal ? ($record->internalRemarks ?? '') : '',
            'start' => self::wallTime($record->startsAt->getTimestamp(), $zone),
            'end' => self::wallTime($record->endsAt->getTimestamp(), $zone),
            'status' => $record->status?->value,
            'organizer' => $record->organizer,
            'contact_internal_only' => $record->contactInternalOnly,
            'rental_status' => $record->rentalStatus,
            'renter' => $record->renter,
            'external_party_name' => $record->externalPartyName ?? '',
            'external_party_contact' => $internal ? ($record->externalPartyContact ?? '') : '',
            'block_reason' => $record->blockReason,
            'block_note' => $record->blockNote ?? '',
            'parishes' => $record->parishes,
            'rooms' => $record->rooms,
            'equipment' => $record->equipment,
            'contributors' => $record->contributors,
            'roles' => self::assignmentValues($record->roles),
            'services' => self::assignmentValues($record->services),
            'publish_website' => $record->publishWebsite,
            'publish_local_press' => $record->publishLocalPress,
            'publish_notice_board' => $record->publishNoticeBoard,
            'publication_areas' => $record->publicationAreas,
            'print_channels' => $record->printChannels,
            'advertising_channels' => $record->advertisingChannels,
            'registration_deadline' => $record->registrationDeadline === null ? '' : self::wallTime($record->registrationDeadline->getTimestamp(), $zone),
            'registration_person' => $record->registrationPerson,
        ];
    }

    /**
     * Copies the documents of the source that the duplicate keeps (FR-SER-003 criterion 3); a copy the
     * new booking cannot take, for its rights or the tenant's space, is left out and named.
     *
     * @return list<string> the titles of the documents that were not copied
     */
    private function copyDocuments(Request $request, int $id, int $account): array
    {
        $input = Validator::make($request->all(), ['source' => ['nullable', 'integer'], 'documents' => ['nullable', 'array'], 'documents.*' => ['integer']])->validate();
        $source = self::number($input['source'] ?? null);
        $kept = self::numbers($input['documents'] ?? null);
        if ($source === null || $kept === [] || $this->bookings->find($source) === null) {
            return [];
        }
        $missed = [];
        foreach ($this->documents->of($source) as $document) {
            if (! in_array($document->id, $kept, true)) {
                continue;
            }
            $path = (string) tempnam(sys_get_temp_dir(), 'copy');
            try {
                file_put_contents($path, $this->documents->content($document));
                if (! is_int($this->documents->add($id, $path, $document->fileName, $document->audience, $document->label ?? '', $account))) {
                    $missed[] = $document->title();
                }
            } finally {
                @unlink($path);
            }
        }

        return $missed;
    }

    public function update(Request $request, int $booking): RedirectResponse
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        if (! $this->bookings->access($record, $account)->edit) {
            throw new AccessDeniedHttpException;
        }
        $draft = $this->draft($request, $record->kind);
        if ($record->series !== null && $request->input('scope') === 'series') {
            // A change to the series reaches its future occurrences only (ADR-0058 item 10).
            $refused = array_values(array_filter($this->series->applyToFuture($record->id, $draft, $account), static fn (SeriesChange $change): bool => $change->problems !== null));
            Inertia::flash('toast', $refused === []
                ? ['type' => 'success', 'message' => __('series.saved')]
                : ['type' => 'warning', 'message' => __('series.saved_partly', ['count' => (string) count($refused), 'bookings' => $this->seriesPages->named($refused)])]);

            return to_route('series.show', $record->series);
        }
        $problems = $this->bookings->update($record->id, $draft, $account);
        if ($problems !== null) {
            $this->refuse($problems, $account);
        }
        $warnings = array_filter([$this->absentWarning($record->id, $account), $this->approvalWarning($record->id)], is_string(...));
        Inertia::flash('toast', $warnings === []
            ? ['type' => 'success', 'message' => __('bookings.saved')]
            : ['type' => 'warning', 'message' => implode(' ', $warnings)]);

        return to_route('bookings.show', $record->id);
    }

    public function destroy(Request $request, int $booking): RedirectResponse
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        Validator::make($request->all(), ['confirm' => ['accepted']], ['confirm.accepted' => __('bookings.delete_confirm_required')])->validate();
        if (! $this->bookings->delete($record->id, $account)) {
            throw new AccessDeniedHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('bookings.deleted')]);

        return to_route('bookings.index');
    }

    /**
     * A booking the account may see: not deleted, or deleted by it, or seen by an administrator of
     * the tenant (ADR-0051 item 3); otherwise not found.
     */
    /**
     * The warning that a saved booking assigns an absent person, naming each and the type, as the
     * account may read them; the save stands (FR-ABS-028, ADR-0095 item 7).
     */
    private function absentWarning(int $id, int $account): ?string
    {
        $booking = $this->bookings->find($id);
        if ($booking === null) {
            return null;
        }
        $absent = $this->absent->of([$booking], $account, [$booking->id => $booking->contactInternalOnly && ! $this->bookings->access($booking, $account)->internal]);
        if (! isset($absent[$booking->id])) {
            return null;
        }
        $text = __('bookings.saved_with_absent', ['persons' => AbsentPersons::written($absent[$booking->id])]);

        return is_string($text) ? $text : null;
    }

    /**
     * The notice that a saved booking waits for its room approval before the website shows it, naming
     * its rooms; the save stands (FR-BKG-022 criterion 1, ADR-0098 item 10).
     */
    private function approvalWarning(int $id): ?string
    {
        $booking = $this->bookings->find($id);
        if ($booking === null || $this->publication->state($booking) !== WebPublicationState::ApprovalOutstanding) {
            return null;
        }
        $rooms = $this->roomCodes();
        $text = __('bookings.saved_awaiting_approval', ['rooms' => implode(', ', array_map(static fn (int $room): string => $rooms[$room] ?? '', $booking->rooms))]);

        return is_string($text) ? $text : null;
    }

    private function visible(int $id, int $account): Booking
    {
        $booking = $this->bookings->find($id);
        if ($booking === null || ($booking->deletedAt !== null && $booking->deletedBy !== $account && ! $this->permissions->allows($account, Permission::AdministerTenant))) {
            throw new NotFoundHttpException;
        }

        return $booking;
    }

    /** The booking as the form sent it, typed but not yet checked against the rules. */
    private function draft(Request $request, BookingKind $kind): BookingDraft
    {
        $input = Validator::make($request->all(), [
            'title' => ['nullable', 'string'],
            'short_title' => ['nullable', 'string'],
            'topic' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'internal_remarks' => ['nullable', 'string'],
            'start' => ['nullable', 'string'],
            'end' => ['nullable', 'string'],
            'duration' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(EventStatus::class)],
            'organizer' => ['nullable', 'integer'],
            'contact_internal_only' => ['nullable', 'boolean'],
            'rental_status' => ['nullable', 'integer'],
            'renter' => ['nullable', 'integer'],
            'external_party_name' => ['nullable', 'string'],
            'external_party_contact' => ['nullable', 'string'],
            'block_reason' => ['nullable', 'integer'],
            'block_note' => ['nullable', 'string'],
            'parishes' => ['nullable', 'array'],
            'parishes.*' => ['integer'],
            'rooms' => ['nullable', 'array'],
            'rooms.*' => ['integer'],
            'equipment' => ['nullable', 'array'],
            'equipment.*' => ['integer'],
            'contributors' => ['nullable', 'array'],
            'contributors.*' => ['integer'],
            'roles' => ['nullable', 'array'],
            'roles.*.role' => ['required', 'integer'],
            'roles.*.person' => ['nullable', 'integer'],
            'roles.*.note' => ['nullable', 'string'],
            'services' => ['nullable', 'array'],
            'services.*.service' => ['required', 'integer'],
            'services.*.person' => ['nullable', 'integer'],
            'services.*.note' => ['nullable', 'string'],
            'publish_website' => ['nullable', 'boolean'],
            'publish_local_press' => ['nullable', 'boolean'],
            'publish_notice_board' => ['nullable', 'boolean'],
            'publication_areas' => ['nullable', 'array'],
            'publication_areas.*' => ['integer'],
            'print_channels' => ['nullable', 'array'],
            'print_channels.*' => ['integer'],
            'advertising_channels' => ['nullable', 'array'],
            'advertising_channels.*' => ['integer'],
            'confirmed' => ['nullable', 'array'],
            'confirmed.*' => ['string'],
            'registration_deadline' => ['nullable', 'string'],
            'registration_person' => ['nullable', 'integer'],
        ])->validate();

        return new BookingDraft(
            $kind,
            self::text($input['title'] ?? null),
            self::text($input['start'] ?? null),
            self::text($input['end'] ?? null),
            self::number($input['duration'] ?? null),
            self::text($input['short_title'] ?? null),
            self::text($input['topic'] ?? null),
            self::text($input['description'] ?? null),
            self::text($input['internal_remarks'] ?? null),
            EventStatus::tryFrom(self::text($input['status'] ?? null)),
            self::number($input['organizer'] ?? null),
            (bool) ($input['contact_internal_only'] ?? false),
            self::number($input['rental_status'] ?? null),
            self::text($input['external_party_name'] ?? null),
            self::text($input['external_party_contact'] ?? null),
            self::number($input['block_reason'] ?? null),
            self::text($input['block_note'] ?? null),
            self::numbers($input['parishes'] ?? []),
            self::numbers($input['rooms'] ?? []),
            self::numbers($input['equipment'] ?? []),
            self::numbers($input['contributors'] ?? []),
            self::assignments($input['roles'] ?? [], 'role'),
            self::assignments($input['services'] ?? [], 'service'),
            (bool) ($input['publish_website'] ?? false),
            (bool) ($input['publish_local_press'] ?? false),
            (bool) ($input['publish_notice_board'] ?? false),
            array_values(array_filter(is_array($input['confirmed'] ?? null) ? $input['confirmed'] : [], is_string(...))),
            self::number($input['renter'] ?? null),
            publicationAreas: self::numbers($input['publication_areas'] ?? []),
            printChannels: self::numbers($input['print_channels'] ?? []),
            advertisingChannels: self::numbers($input['advertising_channels'] ?? []),
            registrationDeadline: self::text($input['registration_deadline'] ?? null),
            registrationPerson: self::number($input['registration_person'] ?? null),
        );
    }

    /**
     * What the form offers: the active parishes, rooms and equipment and those the booking holds,
     * the people of the directory, the kinds and their values, and the limits.
     *
     * @return array<string, mixed>
     */
    private function choices(?Booking $booking, int $account): array
    {
        return [
            'parishes' => array_values(array_map(static fn (ParishSummary $parish): array => ['id' => $parish->id, 'name' => $parish->name], array_filter($this->parishes->all(), static fn (ParishSummary $parish): bool => $parish->active || in_array($parish->id, $booking->parishes ?? [], true)))),
            'rooms' => array_values(array_map(static fn (RoomSummary $room): array => ['id' => $room->id, 'name' => $room->shortCode.' '.$room->name], array_filter($this->resources->rooms(), static fn (RoomSummary $room): bool => $room->active || in_array($room->id, $booking->rooms ?? [], true)))),
            'equipment' => array_values(array_map(static fn (EquipmentSummary $piece): array => ['id' => $piece->id, 'name' => $piece->name], array_filter($this->resources->equipment(), static fn (EquipmentSummary $piece): bool => $piece->active || in_array($piece->id, $booking->equipment ?? [], true)))),
            'roles' => $this->offered(CatalogKind::Role, $booking->roles ?? []),
            'services' => $this->offered(CatalogKind::Service, $booking->services ?? []),
            'people' => $this->selectablePeople($booking),
            'kinds' => array_map(static fn (BookingKind $kind): string => $kind->value, $booking === null ? $this->bookings->creatableKinds($account) : [$booking->kind]),
            'statuses' => array_map(static fn (EventStatus $status): string => $status->value, EventStatus::cases()),
            'rentalStatuses' => $this->offeredEntries(CatalogKind::RentalStatus, $booking?->rentalStatus),
            'blockReasons' => $this->offeredEntries(CatalogKind::BlockReason, $booking?->blockReason),
            'publicationAreas' => array_values(array_filter($this->areas(), static fn (array $area): bool => $area['active'] || in_array($area['id'], $booking->publicationAreas ?? [], true))),
            'printChannels' => $this->offeredList(CatalogKind::PrintChannel, $booking->printChannels ?? []),
            'advertisingChannels' => $this->offeredList(CatalogKind::AdvertisingChannel, $booking->advertisingChannels ?? []),
            // The fields of event registration, only with its module on (FR-REG-001, ADR-0104 item 2).
            'registration' => $this->modules->isEnabled(OptionalModules::REGISTRATION),
            'limits' => [
                'title' => Bookings::TITLE_LENGTH,
                'shortTitle' => Bookings::SHORT_TITLE_LENGTH,
                'topic' => Bookings::TOPIC_LENGTH,
                'description' => Bookings::DESCRIPTION_LENGTH,
                'remarks' => Bookings::REMARKS_LENGTH,
                'partyName' => Bookings::PARTY_NAME_LENGTH,
                'partyContact' => Bookings::PARTY_CONTACT_LENGTH,
                'blockNote' => Bookings::BLOCK_NOTE_LENGTH,
                'roleNote' => Bookings::ROLE_NOTE_LENGTH,
                'serviceNote' => Bookings::SERVICE_NOTE_LENGTH,
            ],
        ];
    }

    /**
     * The fields of a booking the account may read, as the booking page and its print view show them
     * (INT-EXP-017): internal remarks, an internal contact and notes only for whoever may edit it.
     *
     * @return array<string, mixed>
     */
    private function details(Booking $record, BookingAccess $access): array
    {
        $rooms = $this->roomCodes();
        $persons = [...$record->contributors, ...array_map(static fn (BookingAssignment $a): ?int => $a->person, [...$record->roles, ...$record->services])];
        $names = $this->people->names(array_values(array_unique(array_filter([$record->organizer, ...$persons], is_int(...)))));
        $name = static fn (?int $person): ?string => $person === null ? null : ($names[$person] ?? null)?->display();
        $organizer = $record->organizer !== null && (! $record->contactInternalOnly || $access->internal) && isset($names[$record->organizer])
            ? ['id' => $record->organizer, 'name' => $names[$record->organizer]->display()]
            : null;

        return [
            'id' => $record->id,
            'kind' => $record->kind->value,
            'title' => $record->title,
            'shortTitle' => $record->shortTitle,
            'topic' => $record->topic,
            'description' => $record->description,
            'internalRemarks' => $access->internal ? $record->internalRemarks : null,
            'start' => $record->startsAt->getTimestamp(),
            'end' => $record->endsAt->getTimestamp(),
            'status' => $record->status?->value,
            'organizer' => $organizer,
            'contactInternalOnly' => $record->contactInternalOnly,
            'rentalStatus' => $this->rentalStatus($record->rentalStatus),
            'renter' => $record->renter === null ? null : $this->people->displayName($record->renter),
            'renterId' => $record->renter,
            'externalPartyName' => $record->externalPartyName,
            'externalPartyContact' => $access->internal ? $record->externalPartyContact : null,
            'blockReason' => $record->blockReason === null ? null : $this->entryName($this->entries(CatalogKind::BlockReason)[$record->blockReason] ?? null),
            'blockNote' => $record->blockNote,
            'parishes' => array_map(fn (int $id): string => $this->parishNames()[$id] ?? '', $record->parishes),
            'rooms' => array_map(static fn (int $id): string => $rooms[$id] ?? '', $record->rooms),
            'equipment' => array_map(fn (int $id): string => $this->equipmentNames()[$id] ?? '', $record->equipment),
            'createdAt' => $record->createdAt->getTimestamp(),
            'lastChangedAt' => $record->lastChangedAt->getTimestamp(),
            'createdBy' => $this->accountName($record->createdBy),
            'lastChangedBy' => $this->accountName($record->lastChangedBy),
            'deletedAt' => $record->deletedAt?->getTimestamp(),
            'contributors' => array_values(array_filter(array_map($name, $record->contributors), is_string(...))),
            // Each person on a booking leads to their card (FR-DIR-021).
            'contributorIds' => array_values(array_filter($record->contributors, static fn (int $person): bool => isset($names[$person]))),
            'roles' => $this->shown($record->roles, CatalogKind::Role, $names, $access->internal),
            'services' => $this->shown($record->services, CatalogKind::Service, $names, $access->internal),
            'publicationAreas' => array_values(array_map(static fn (array $area): string => $area['name'], array_filter($this->areas(), static fn (array $area): bool => in_array($area['id'], $record->publicationAreas, true)))),
            'printChannels' => $this->names(CatalogKind::PrintChannel, $record->printChannels),
            'advertisingChannels' => $this->names(CatalogKind::AdvertisingChannel, $record->advertisingChannels),
            'registration' => $this->registration($record),
            'webPublication' => $this->publication->state($record)->value,
            'publication' => array_keys(array_filter([
                'website' => $record->publishWebsite,
                'local_press' => $record->publishLocalPress,
                'notice_board' => $record->publishNoticeBoard,
            ])),
        ];
    }

    /**
     * The registration deadline and contact of an event, only with the module on (FR-REG-002 and
     * FR-REG-003 criterion 3, ADR-0104 item 2).
     *
     * @return array{deadline: ?int, person: ?string, personId: ?int}|null
     */
    private function registration(Booking $record): ?array
    {
        if ($record->kind !== BookingKind::Event || ! $this->modules->isEnabled(OptionalModules::REGISTRATION)) {
            return null;
        }

        return [
            'deadline' => $record->registrationDeadline?->getTimestamp(),
            'person' => $record->registrationPerson === null ? null : $this->people->displayName($record->registrationPerson),
            'personId' => $record->registrationPerson,
        ];
    }

    /**
     * Role assignments or services as the detail view shows them: the entry's name, the person's
     * name, and the internal note only to an account that reads internal data (ADR-0052 item 8).
     *
     * @param  list<BookingAssignment>  $assignments
     * @param  array<int, PersonName>  $names
     * @return list<array{name: string, key: ?string, person: ?string, note: ?string}>
     */
    private function shown(array $assignments, CatalogKind $kind, array $names, bool $internal): array
    {
        $entries = $this->entries($kind);

        return array_map(fn (BookingAssignment $a): array => [
            'name' => $this->entryName($entries[$a->entry] ?? null),
            'key' => ($entries[$a->entry] ?? null)?->key,
            'person' => $a->person === null ? null : ($names[$a->person] ?? null)?->display(),
            'note' => $internal ? $a->note : null,
            'personId' => $a->person !== null && isset($names[$a->person]) ? $a->person : null,
        ], $assignments);
    }

    /**
     * The active entries of a catalog and those the booking holds, with their names and, for a
     * service, its key (a collection names a purpose, ADR-0052 item 4).
     *
     * @param  list<BookingAssignment>  $held
     * @return list<array{id: int, name: string, key: ?string}>
     */
    private function offered(CatalogKind $kind, array $held): array
    {
        $holds = array_map(static fn (BookingAssignment $a): int => $a->entry, $held);

        return array_values(array_map(
            fn (CatalogEntry $entry): array => ['id' => $entry->id, 'name' => $this->entryName($entry), 'key' => $entry->key],
            array_filter($this->entries($kind), static fn (CatalogEntry $entry): bool => $entry->active || in_array($entry->id, $holds, true)),
        ));
    }

    /**
     * The active block reasons or rental statuses and the one the booking holds (ADR-0057).
     *
     * @return list<array{id: int, name: string, key: ?string}>
     */
    private function offeredEntries(CatalogKind $kind, ?int $held): array
    {
        return array_values(array_map(
            fn (CatalogEntry $entry): array => ['id' => $entry->id, 'name' => $this->entryName($entry), 'key' => $entry->key],
            array_filter($this->entries($kind), static fn (CatalogEntry $entry): bool => $entry->active || $entry->id === $held),
        ));
    }

    /**
     * The active entries of a catalog a booking holds several of, and those it holds (ADR-0098 item 3).
     *
     * @param  list<int>  $held
     * @return list<array{id: int, name: string}>
     */
    private function offeredList(CatalogKind $kind, array $held): array
    {
        return array_values(array_map(
            fn (CatalogEntry $entry): array => ['id' => $entry->id, 'name' => $this->entryName($entry)],
            array_filter($this->entries($kind), static fn (CatalogEntry $entry): bool => $entry->active || in_array($entry->id, $held, true)),
        ));
    }

    /**
     * The names of the entries a booking holds, in the catalog's order.
     *
     * @param  list<int>  $held
     * @return list<string>
     */
    private function names(CatalogKind $kind, array $held): array
    {
        return array_values(array_map(
            fn (CatalogEntry $entry): string => $this->entryName($entry),
            array_filter($this->entries($kind), static fn (CatalogEntry $entry): bool => in_array($entry->id, $held, true)),
        ));
    }

    /**
     * A rental status by its shipped key and its name, as the pages show it.
     *
     * @return array{key: ?string, name: string}|null
     */
    private function rentalStatus(?int $id): ?array
    {
        if ($id === null) {
            return null;
        }
        $entry = $this->entries(CatalogKind::RentalStatus)[$id] ?? null;

        return ['key' => $entry?->key, 'name' => $this->entryName($entry)];
    }

    /**
     * The publication areas in display order, each named with its layer and, for a sub-area, its
     * parent (ADR-0063 items 1 and 6).
     *
     * @return list<array{id: int, name: string, active: bool}>
     */
    private function areas(): array
    {
        $entries = $this->entries(CatalogKind::PublicationArea);

        return array_values(array_map(fn (CatalogEntry $area): array => [
            'id' => $area->id,
            'name' => __('catalogs.layer.'.($area->layer->value ?? '')).': '.($area->parent === null ? '' : $this->entryName($entries[$area->parent] ?? null).' › ').$this->entryName($area),
            'active' => $area->active,
        ], $entries));
    }

    /** @return array<int, CatalogEntry> */
    private function entries(CatalogKind $kind): array
    {
        $entries = [];
        foreach ($this->catalogs->entries($kind) as $entry) {
            $entries[$entry->id] = $entry;
        }

        return $entries;
    }

    private function entryName(?CatalogEntry $entry): string
    {
        return $entry === null ? '' : $this->catalogNames->of($entry);
    }

    /**
     * @param  list<BookingAssignment>  $assignments
     * @return list<array{entry: int, person: ?int, note: string}>
     */
    private static function assignmentValues(array $assignments): array
    {
        return array_map(static fn (BookingAssignment $a): array => ['entry' => $a->entry, 'person' => $a->person, 'note' => $a->note ?? ''], $assignments);
    }

    /**
     * The rows of roles or services as the form sent them.
     *
     * @return list<BookingAssignment>
     */
    private static function assignments(mixed $rows, string $entry): array
    {
        if (! is_array($rows)) {
            return [];
        }

        return array_values(array_map(static fn (mixed $row): BookingAssignment => new BookingAssignment(
            self::number(is_array($row) ? ($row[$entry] ?? null) : null) ?? 0,
            self::number(is_array($row) ? ($row['person'] ?? null) : null),
            self::text(is_array($row) ? ($row['note'] ?? null) : null),
        ), $rows));
    }

    /** @return array<string, mixed> */
    private static function access(BookingAccess $access): array
    {
        return ['edit' => $access->edit, 'delete' => $access->delete, 'missing' => $access->missing?->label()];
    }

    /**
     * The series position of each occurrence: the first by start, or a member (the enumeration Series
     * position, ADR-0058 item 11).
     *
     * @param  list<Booking>  $bookings
     * @return array<int, string>
     */
    private static function positions(array $bookings): array
    {
        $first = [];
        foreach ($bookings as $booking) {
            if ($booking->series !== null && $booking->deletedAt === null && (! isset($first[$booking->series]) || $booking->startsAt < $first[$booking->series]->startsAt)) {
                $first[$booking->series] = $booking;
            }
        }
        $positions = [];
        foreach ($bookings as $booking) {
            if ($booking->series !== null) {
                $positions[$booking->id] = ($first[$booking->series] ?? null)?->id === $booking->id ? 'first' : 'member';
            }
        }

        return $positions;
    }

    /**
     * Every refusal of the save, each on its field (FR-EVT-029); a hard conflict names the resource,
     * the booking that holds it and its time, and a coupling with its reason (FR-BKG-014, FR-BKG-008).
     */
    private function refuse(BookingProblems $problems, int $account): never
    {
        if ($problems->duplicates !== []) {
            Inertia::flash('duplicates', array_values(array_filter(array_map(fn (int $id): ?array => $this->resembling($id, $account), $problems->duplicates))));
        }
        if ($problems->warnings !== []) {
            Inertia::flash('warnings', array_map(fn (Obstacle $warning): array => ['key' => $warning->key(), 'text' => $this->texts->warning($warning)], $problems->warnings));
        }
        $messages = array_map(static fn (BookingProblem $problem): array => [__($problem->message())], $problems->fields);
        $conflicts = [];
        foreach ($problems->conflicts as $conflict) {
            $conflicts[$conflict->kind === ResourceKind::Room ? 'rooms' : 'equipment'][] = $this->texts->conflict($conflict);
        }

        throw ValidationException::withMessages(array_map(static fn (array $lines): string => implode(' ', $lines), $conflicts + $messages));
    }

    /**
     * A resembling booking as the warning names it: title, start, rooms and, under the rule of the
     * detail view, the organizer (FR-EVT-030 criterion 1, ADR-0065 item 4).
     *
     * @return array{key: string, id: int, title: string, start: int, organizer: ?string, rooms: list<string>}|null
     */
    private function resembling(int $id, int $account): ?array
    {
        $booking = $this->bookings->find($id);
        if ($booking === null) {
            return null;
        }
        $rooms = $this->roomCodes();
        $shown = $booking->organizer !== null && (! $booking->contactInternalOnly || $this->bookings->access($booking, $account)->internal);

        return [
            'key' => "duplicate:{$id}",
            'id' => $id,
            'title' => $booking->title,
            'start' => $booking->startsAt->getTimestamp(),
            'organizer' => $shown ? $this->people->displayName($booking->organizer) : null,
            'rooms' => array_map(static fn (int $room): string => $rooms[$room] ?? '', $booking->rooms),
        ];
    }

    /** @return array<int, string> */
    private function roomCodes(): array
    {
        $codes = [];
        foreach ($this->resources->rooms() as $room) {
            $codes[$room->id] = $room->shortCode;
        }

        return $codes;
    }

    /**
     * Rooms by their names, as a printed page names them to people outside (ADR-0061 item 4).
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function roomNames(array $ids): array
    {
        $names = [];
        foreach ($this->resources->rooms() as $room) {
            $names[$room->id] = $room->name;
        }

        return array_map(static fn (int $id): string => $names[$id] ?? '', $ids);
    }

    /** @return array<int, string> */
    private function equipmentNames(): array
    {
        $names = [];
        foreach ($this->resources->equipment() as $piece) {
            $names[$piece->id] = $piece->name;
        }

        return $names;
    }

    /** @return array<int, string> */
    private function parishNames(): array
    {
        $names = [];
        foreach ($this->parishes->all() as $parish) {
            $names[$parish->id] = $parish->name;
        }

        return $names;
    }

    /** An account by its person's name, without contact details (FR-EVT-024, FR-EVT-045). */
    private function accountName(int $account): ?string
    {
        $person = $this->accounts->find($account)?->personId;
        $name = $person === null ? null : ($this->people->names([$person])[$person] ?? null);

        return $name?->display();
    }

    private static function wallTime(int $seconds, string $zone): string
    {
        return substr(str_replace(' ', 'T', Zones::wallTime(new DateTimeImmutable("@{$seconds}"), $zone)), 0, 16);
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

    private static function number(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /** @return list<int> */
    private static function numbers(mixed $values): array
    {
        return is_array($values) ? array_values(array_map(static fn (mixed $value): int => (int) $value, array_filter($values, is_numeric(...)))) : [];
    }
}
