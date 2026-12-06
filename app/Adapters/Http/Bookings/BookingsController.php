<?php

declare(strict_types=1);

namespace App\Adapters\Http\Bookings;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAccess;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDocument;
use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\DocumentAudience;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Zones;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use IntlDateFormatter;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The booking record's pages for every signed-in account (FR-EVT-001 to FR-EVT-039, ADR-0050 to
 * ADR-0052): the list, the form to create and to edit, the detail view and deleting an erroneous
 * entry. The Scheduling module checks every right again.
 */
final readonly class BookingsController
{
    public function __construct(
        private Bookings $bookings,
        private Parishes $parishes,
        private ResourceCatalog $resources,
        private People $people,
        private Permissions $permissions,
        private Regional $regional,
        private Accounts $accounts,
        private BookingCatalogs $catalogs,
        private BookingDocuments $documents,
    ) {}

    public function index(Request $request): Response
    {
        $bookings = $this->bookings->all();
        $rooms = $this->roomCodes();

        return Inertia::render('bookings/Bookings', [
            'bookings' => array_map(fn (Booking $booking): array => [
                'id' => $booking->id,
                'kind' => $booking->kind->value,
                'title' => $booking->title,
                'start' => $booking->startsAt->getTimestamp(),
                'end' => $booking->endsAt->getTimestamp(),
                'status' => $booking->status?->value,
                'rentalStatus' => $booking->rentalStatus?->value,
                'parishes' => array_map(fn (int $id): string => $this->parishCodes()[$id] ?? '', $booking->parishes),
                'rooms' => array_map(static fn (int $id): string => $rooms[$id] ?? '', $booking->rooms),
            ], $bookings),
            'mayCreate' => $this->bookings->mayCreate(self::account($request)),
        ]);
    }

    public function create(Request $request): Response
    {
        if (! $this->bookings->mayCreate(self::account($request))) {
            throw new AccessDeniedHttpException;
        }

        return Inertia::render('bookings/BookingForm', ['booking' => null] + $this->choices(null));
    }

    public function store(Request $request): RedirectResponse
    {
        $account = self::account($request);
        if (! $this->bookings->mayCreate($account)) {
            throw new AccessDeniedHttpException;
        }
        $kind = Validator::make($request->all(), ['kind' => ['required', Rule::enum(BookingKind::class)]])->validate()['kind'];
        $id = $this->bookings->create($this->draft($request, BookingKind::from(self::text($kind))), $account);
        if ($id instanceof BookingProblems) {
            $this->refuse($id);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('bookings.created')]);

        return to_route('bookings.show', $id);
    }

    public function show(Request $request, int $booking): Response
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        $access = $this->bookings->access($record, $account);
        $rooms = $this->roomCodes();
        $persons = [...$record->contributors, ...array_map(static fn (BookingAssignment $a): ?int => $a->person, [...$record->roles, ...$record->services])];
        $names = $this->people->names(array_values(array_unique(array_filter([$record->organizer, ...$persons], is_int(...)))));
        $name = static fn (?int $person): ?string => $person === null ? null : ($names[$person] ?? null)?->display();
        $organizer = $record->organizer !== null && (! $record->contactInternalOnly || $access->internal) && isset($names[$record->organizer])
            ? ['id' => $record->organizer, 'name' => $names[$record->organizer]->display()]
            : null;

        return Inertia::render('bookings/Booking', [
            'booking' => [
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
                'rentalStatus' => $record->rentalStatus?->value,
                'externalPartyName' => $record->externalPartyName,
                'externalPartyContact' => $access->internal ? $record->externalPartyContact : null,
                'blockReason' => $record->blockReason?->value,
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
                'roles' => $this->shown($record->roles, CatalogKind::Role, $names, $access->internal),
                'services' => $this->shown($record->services, CatalogKind::Service, $names, $access->internal),
                'publication' => array_keys(array_filter([
                    'website' => $record->publishWebsite,
                    'local_press' => $record->publishLocalPress,
                    'notice_board' => $record->publishNoticeBoard,
                ])),
            ],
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
            'access' => self::access($access),
        ]);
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
        $zone = $this->regional->current()->timeZone;

        return Inertia::render('bookings/BookingForm', [
            'booking' => [
                'id' => $record->id,
                'kind' => $record->kind->value,
                'title' => $record->title,
                'short_title' => $record->shortTitle ?? '',
                'topic' => $record->topic ?? '',
                'description' => $record->description ?? '',
                'internal_remarks' => $record->internalRemarks ?? '',
                'start' => self::wallTime($record->startsAt->getTimestamp(), $zone),
                'end' => self::wallTime($record->endsAt->getTimestamp(), $zone),
                'status' => $record->status?->value,
                'organizer' => $record->organizer,
                'contact_internal_only' => $record->contactInternalOnly,
                'rental_status' => $record->rentalStatus?->value,
                'external_party_name' => $record->externalPartyName ?? '',
                'external_party_contact' => $record->externalPartyContact ?? '',
                'block_reason' => $record->blockReason?->value,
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
            ],
        ] + $this->choices($record));
    }

    public function update(Request $request, int $booking): RedirectResponse
    {
        $account = self::account($request);
        $record = $this->visible($booking, $account);
        if (! $this->bookings->access($record, $account)->edit) {
            throw new AccessDeniedHttpException;
        }
        $problems = $this->bookings->update($record->id, $this->draft($request, $record->kind), $account);
        if ($problems !== null) {
            $this->refuse($problems);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('bookings.saved')]);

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
            'rental_status' => ['nullable', Rule::enum(RentalStatus::class)],
            'external_party_name' => ['nullable', 'string'],
            'external_party_contact' => ['nullable', 'string'],
            'block_reason' => ['nullable', Rule::enum(BlockReason::class)],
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
            'confirmed' => ['nullable', 'array'],
            'confirmed.*' => ['string'],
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
            RentalStatus::tryFrom(self::text($input['rental_status'] ?? null)),
            self::text($input['external_party_name'] ?? null),
            self::text($input['external_party_contact'] ?? null),
            BlockReason::tryFrom(self::text($input['block_reason'] ?? null)),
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
        );
    }

    /**
     * What the form offers: the active parishes, rooms and equipment and those the booking holds,
     * the people of the directory, the kinds and their values, and the limits.
     *
     * @return array<string, mixed>
     */
    private function choices(?Booking $booking): array
    {
        return [
            'parishes' => array_values(array_map(static fn (ParishSummary $parish): array => ['id' => $parish->id, 'name' => $parish->name], array_filter($this->parishes->all(), static fn (ParishSummary $parish): bool => $parish->active || in_array($parish->id, $booking->parishes ?? [], true)))),
            'rooms' => array_values(array_map(static fn (RoomSummary $room): array => ['id' => $room->id, 'name' => $room->shortCode.' '.$room->name], array_filter($this->resources->rooms(), static fn (RoomSummary $room): bool => $room->active || in_array($room->id, $booking->rooms ?? [], true)))),
            'equipment' => array_values(array_map(static fn (EquipmentSummary $piece): array => ['id' => $piece->id, 'name' => $piece->name], array_filter($this->resources->equipment(), static fn (EquipmentSummary $piece): bool => $piece->active || in_array($piece->id, $booking->equipment ?? [], true)))),
            'roles' => $this->offered(CatalogKind::Role, $booking->roles ?? []),
            'services' => $this->offered(CatalogKind::Service, $booking->services ?? []),
            'people' => array_map(static fn (int $id, PersonName $name): array => ['id' => $id, 'name' => $name->display()], array_keys($this->people->everyone()), array_values($this->people->everyone())),
            'kinds' => array_map(static fn (BookingKind $kind): string => $kind->value, BookingKind::cases()),
            'statuses' => array_map(static fn (EventStatus $status): string => $status->value, EventStatus::cases()),
            'rentalStatuses' => array_map(static fn (RentalStatus $status): string => $status->value, RentalStatus::cases()),
            'blockReasons' => array_map(static fn (BlockReason $reason): string => $reason->value, BlockReason::cases()),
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

        return array_map(static fn (BookingAssignment $a): array => [
            'name' => self::entryName($entries[$a->entry] ?? null),
            'key' => ($entries[$a->entry] ?? null)?->key,
            'person' => $a->person === null ? null : ($names[$a->person] ?? null)?->display(),
            'note' => $internal ? $a->note : null,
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
            static fn (CatalogEntry $entry): array => ['id' => $entry->id, 'name' => self::entryName($entry), 'key' => $entry->key],
            array_filter($this->entries($kind), static fn (CatalogEntry $entry): bool => $entry->active || in_array($entry->id, $holds, true)),
        ));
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

    private static function entryName(?CatalogEntry $entry): string
    {
        $label = $entry?->defaultLabel();

        return $label === null ? ($entry->name ?? '') : self::text(__($label));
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
     * Every refusal of the save, each on its field (FR-EVT-029); a hard conflict names the resource,
     * the booking that holds it and its time, and a coupling with its reason (FR-BKG-014, FR-BKG-008).
     */
    private function refuse(BookingProblems $problems): never
    {
        if ($problems->warnings !== []) {
            Inertia::flash('warnings', array_map(fn (Obstacle $warning): array => ['key' => $warning->key(), 'text' => $this->warning($warning)], $problems->warnings));
        }
        $messages = array_map(static fn (BookingProblem $problem): array => [__($problem->message())], $problems->fields);
        $conflicts = [];
        foreach ($problems->conflicts as $conflict) {
            $conflicts[$conflict->kind === ResourceKind::Room ? 'rooms' : 'equipment'][] = $this->conflict($conflict);
        }

        throw ValidationException::withMessages(array_map(static fn (array $lines): string => implode(' ', $lines), $conflicts + $messages));
    }

    private function conflict(HardConflict $conflict): string
    {
        $values = $this->holder($conflict->kind, $conflict->resource, $conflict->booking);
        if ($conflict->coupling === null) {
            return __('bookings.conflict.taken', $values);
        }
        $coupling = $this->coupling($conflict->coupling, $conflict->resource);
        if ($coupling === null) {
            return __('bookings.problem.conflict');
        }

        return $coupling['reason'] === null
            ? __('bookings.conflict.coupled', [...$values, 'room' => $coupling['room']])
            : __('bookings.conflict.coupled_reason', [...$values, ...$coupling]);
    }

    /** A soft conflict or tight turnaround in words (FR-EVT-031 criterion 3, FR-BKG-011 criterion 2). */
    private function warning(Obstacle $warning): string
    {
        $values = $this->holder($warning->kind, $warning->resource, $warning->booking);
        if ($warning->type === ObstacleType::Tight) {
            $room = array_values(array_filter($this->resources->rooms(), static fn (RoomSummary $room): bool => $room->id === $warning->resource))[0] ?? null;

            return __('bookings.warning.tight', [...$values, 'before' => (string) ($room->bufferDaysBefore ?? 0), 'after' => (string) ($room->bufferDaysAfter ?? 0)]);
        }
        $coupling = $warning->coupling === null ? null : $this->coupling($warning->coupling, $warning->resource);

        return $coupling === null
            ? __('bookings.warning.soft', $values)
            : __('bookings.warning.soft_coupled', [...$values, 'room' => $coupling['room']]);
    }

    /**
     * The resource and the other booking with its time, as the messages name them.
     *
     * @return array{resource: string, booking: string, from: string, until: string}
     */
    private function holder(ResourceKind $kind, int $resource, int $booking): array
    {
        $holder = $this->bookings->find($booking);
        $formatter = new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::SHORT, IntlDateFormatter::SHORT, $this->regional->current()->timeZone);

        return [
            'resource' => $this->resourceName($kind, $resource),
            'booking' => $holder->title ?? '',
            'from' => $holder === null ? '' : (string) $formatter->format($holder->startsAt),
            'until' => $holder === null ? '' : (string) $formatter->format($holder->endsAt),
        ];
    }

    /**
     * The other room of a coupling, seen from one of its rooms, and its reason.
     *
     * @return array{room: string, reason: ?string}|null
     */
    private function coupling(int $id, int $room): ?array
    {
        foreach ($this->resources->couplings() as $coupling) {
            if ($coupling->id === $id) {
                $other = $coupling->blockingRoomId === $room ? $coupling->blockedRoomId : $coupling->blockingRoomId;

                return ['room' => $this->resourceName(ResourceKind::Room, $other), 'reason' => $coupling->reason];
            }
        }

        return null;
    }

    private function resourceName(ResourceKind $kind, int $id): string
    {
        foreach ($kind === ResourceKind::Room ? $this->resources->rooms() : $this->resources->equipment() as $resource) {
            if ($resource->id === $id) {
                return $resource->name;
            }
        }

        return '';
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
    private function parishCodes(): array
    {
        $codes = [];
        foreach ($this->parishes->all() as $parish) {
            $codes[$parish->id] = $parish->shortCode;
        }

        return $codes;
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
