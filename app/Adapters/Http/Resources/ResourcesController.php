<?php

declare(strict_types=1);

namespace App\Adapters\Http\Resources;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\BuildingSummary;
use App\Modules\Scheduling\Contracts\CouplingSummary;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\ResourceProblem;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Contracts\RoomGroupSummary;
use App\Modules\Scheduling\Contracts\RoomSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The resource catalog for holders of maintain resources for the whole tenant (FR-BKG-001 to
 * FR-BKG-010, ADR-0047 item 12, ADR-0048 item 2): buildings, room groups, rooms, equipment and
 * couplings on one page. Every change is audited by the Scheduling module.
 */
final readonly class ResourcesController
{
    private const array NAME = ['name' => ['required', 'string']];

    private const array BUILDING = ['name' => ['required', 'string'], 'site' => ['required', 'string'], 'colour' => ['nullable', 'string']];

    private const array REASON = ['reason' => ['nullable', 'string']];

    public function __construct(private ResourceCatalog $catalog, private Parishes $parishes) {}

    public function index(): Response
    {
        return Inertia::render('resources/Resources', [
            'parishes' => array_map(static fn (ParishSummary $parish): array => [
                'id' => $parish->id,
                'name' => $parish->name,
                'shortCode' => $parish->shortCode,
                'active' => $parish->active,
            ], $this->parishes->all()),
            'buildings' => array_map(static fn (BuildingSummary $building): array => [
                'id' => $building->id,
                'parish' => $building->parishId,
                'name' => $building->name,
                'site' => $building->site,
                'colour' => $building->colour,
                'active' => $building->active,
            ], $this->catalog->buildings()),
            'groups' => array_map(static fn (RoomGroupSummary $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'kind' => $group->kind->value,
                'active' => $group->active,
            ], $this->catalog->groups()),
            'rooms' => array_map(static fn (RoomSummary $room): array => [
                'id' => $room->id,
                'building' => $room->buildingId,
                'group' => $room->groupId,
                'shortCode' => $room->shortCode,
                'name' => $room->name,
                'bufferBefore' => $room->bufferDaysBefore,
                'bufferAfter' => $room->bufferDaysAfter,
                'colour' => $room->colour,
                'approvalRequired' => $room->approvalRequired,
                'active' => $room->active,
            ], $this->catalog->rooms()),
            'equipment' => array_map(static fn (EquipmentSummary $piece): array => [
                'id' => $piece->id,
                'room' => $piece->roomId,
                'name' => $piece->name,
                'colour' => $piece->colour,
                'approvalRequired' => $piece->approvalRequired,
                'active' => $piece->active,
            ], $this->catalog->equipment()),
            'couplings' => array_map(static fn (CouplingSummary $coupling): array => [
                'id' => $coupling->id,
                'blocking' => $coupling->blockingRoomId,
                'blocked' => $coupling->blockedRoomId,
                'reason' => $coupling->reason,
            ], $this->catalog->couplings()),
            'limits' => [
                'name' => ResourceCatalog::NAME_LENGTH,
                'shortCode' => ResourceCatalog::SHORT_CODE_LENGTH,
                'buffer' => ResourceCatalog::BUFFER_DAYS,
                'reason' => ResourceCatalog::REASON_LENGTH,
            ],
        ]);
    }

    public function storeBuilding(Request $request): RedirectResponse
    {
        $input = $this->validate($request, ['parish' => ['required', 'integer'], ...self::BUILDING]);
        $added = $this->catalog->addBuilding(new BuildingDetails(self::int($input['parish']), self::text($input['name']), self::text($input['site']), self::optional($input['colour'] ?? null)));

        return $this->done($added instanceof ResourceProblem ? $added : null, 'resources.added');
    }

    public function updateBuilding(Request $request, int $building): RedirectResponse
    {
        $input = $this->validate($request, self::BUILDING);

        return $this->done($this->found(fn (): ?ResourceProblem => $this->catalog->changeBuilding($building, self::text($input['name']), self::text($input['site']), self::optional($input['colour'] ?? null))), 'resources.saved');
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $added = $this->catalog->addGroup(self::text($this->validate($request, self::NAME)['name']));

        return $this->done($added instanceof ResourceProblem ? $added : null, 'resources.added');
    }

    public function updateGroup(Request $request, int $group): RedirectResponse
    {
        $name = self::text($this->validate($request, self::NAME)['name']);

        return $this->done($this->found(fn (): ?ResourceProblem => $this->catalog->renameGroup($group, $name)), 'resources.saved');
    }

    public function storeRoom(Request $request): RedirectResponse
    {
        $added = $this->catalog->addRoom($this->room($request));

        return $this->done($added instanceof ResourceProblem ? $added : null, 'resources.added');
    }

    public function updateRoom(Request $request, int $room): RedirectResponse
    {
        $details = $this->room($request);

        return $this->done($this->found(fn (): ?ResourceProblem => $this->catalog->changeRoom($room, $details)), 'resources.saved');
    }

    public function storeEquipment(Request $request): RedirectResponse
    {
        $added = $this->catalog->addEquipment($this->equipment($request));

        return $this->done($added instanceof ResourceProblem ? $added : null, 'resources.added');
    }

    public function updateEquipment(Request $request, int $equipment): RedirectResponse
    {
        $details = $this->equipment($request);

        return $this->done($this->found(fn (): ?ResourceProblem => $this->catalog->changeEquipment($equipment, $details)), 'resources.saved');
    }

    public function activateBuilding(Request $request, int $building): RedirectResponse
    {
        return $this->activate($request, ResourceKind::Building, $building);
    }

    public function activateGroup(Request $request, int $group): RedirectResponse
    {
        return $this->activate($request, ResourceKind::Group, $group);
    }

    public function activateRoom(Request $request, int $room): RedirectResponse
    {
        return $this->activate($request, ResourceKind::Room, $room);
    }

    public function activateEquipment(Request $request, int $equipment): RedirectResponse
    {
        return $this->activate($request, ResourceKind::Equipment, $equipment);
    }

    public function moveBuilding(Request $request, int $building): RedirectResponse
    {
        return $this->move($request, ResourceKind::Building, $building);
    }

    public function moveGroup(Request $request, int $group): RedirectResponse
    {
        return $this->move($request, ResourceKind::Group, $group);
    }

    public function moveRoom(Request $request, int $room): RedirectResponse
    {
        return $this->move($request, ResourceKind::Room, $room);
    }

    public function moveEquipment(Request $request, int $equipment): RedirectResponse
    {
        return $this->move($request, ResourceKind::Equipment, $equipment);
    }

    public function storeCoupling(Request $request): RedirectResponse
    {
        $input = $this->validate($request, ['blocking' => ['required', 'integer'], 'blocked' => ['required', 'integer'], ...self::REASON]);
        $added = $this->catalog->couple(self::int($input['blocking']), self::int($input['blocked']), self::optional($input['reason'] ?? null));

        return $this->done($added instanceof ResourceProblem ? $added : null, 'resources.coupling_added');
    }

    public function updateCoupling(Request $request, int $coupling): RedirectResponse
    {
        $reason = self::optional($this->validate($request, self::REASON)['reason'] ?? null);

        return $this->done($this->found(fn (): ?ResourceProblem => $this->catalog->changeCoupling($coupling, $reason)), 'resources.saved');
    }

    public function destroyCoupling(int $coupling): RedirectResponse
    {
        $this->found(function () use ($coupling): null {
            $this->catalog->uncouple($coupling);

            return null;
        });

        return $this->done(null, 'resources.coupling_removed');
    }

    private function activate(Request $request, ResourceKind $kind, int $id): RedirectResponse
    {
        $active = (bool) $this->validate($request, ['active' => ['required', 'boolean']])['active'];

        return $this->done($this->found(fn (): ?ResourceProblem => $this->catalog->setActive($kind, $id, $active)), 'resources.saved');
    }

    private function move(Request $request, ResourceKind $kind, int $id): RedirectResponse
    {
        $step = self::int($this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step']) === -1 ? -1 : 1;
        $this->found(function () use ($kind, $id, $step): null {
            $this->catalog->move($kind, $id, $step);

            return null;
        });

        return to_route('resources.index');
    }

    private function room(Request $request): RoomDetails
    {
        $input = $this->validate($request, [
            ...self::NAME,
            'building' => ['required', 'integer'],
            'group' => ['required', 'integer'],
            'short_code' => ['required', 'string'],
            'buffer_before' => ['required', 'integer'],
            'buffer_after' => ['required', 'integer'],
            'colour' => ['nullable', 'string'],
            'approval_required' => ['sometimes', 'boolean'],
        ]);

        return new RoomDetails(
            self::int($input['building']),
            self::int($input['group']),
            self::text($input['short_code']),
            self::text($input['name']),
            self::int($input['buffer_before']),
            self::int($input['buffer_after']),
            self::optional($input['colour'] ?? null),
            (bool) ($input['approval_required'] ?? false),
        );
    }

    private function equipment(Request $request): EquipmentDetails
    {
        $input = $this->validate($request, [
            ...self::NAME,
            'room' => ['nullable', 'integer'],
            'colour' => ['nullable', 'string'],
            'approval_required' => ['sometimes', 'boolean'],
        ]);
        $room = $input['room'] ?? null;

        return new EquipmentDetails(self::text($input['name']), is_numeric($room) ? (int) $room : null, self::optional($input['colour'] ?? null), (bool) ($input['approval_required'] ?? false));
    }

    /**
     * @param  array<string, list<string>>  $rules
     * @return array<mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /**
     * Runs a change of a record; one that does not exist is not found.
     *
     * @param  callable(): ?ResourceProblem  $change
     */
    private function found(callable $change): ?ResourceProblem
    {
        try {
            return $change();
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
    }

    /** A refusal becomes a validation error on its field (NFR-SEC-026 criterion 3); otherwise the confirmation. */
    private function done(?ResourceProblem $problem, string $message): RedirectResponse
    {
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem->field() => __($problem->message())]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('resources.index');
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
