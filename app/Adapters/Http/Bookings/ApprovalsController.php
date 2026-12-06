<?php

declare(strict_types=1);

namespace App\Adapters\Http\Bookings;

use App\Modules\Scheduling\Contracts\ApprovalGroup;
use App\Modules\Scheduling\Contracts\ApprovalProblem;
use App\Modules\Scheduling\Contracts\ApprovalQueueEntry;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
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
 * Room and equipment approval (FR-BKG-018 to FR-BKG-021, ADR-0056): the queue of an approver and a
 * decision on one group of a booking. The Scheduling module checks every right again.
 */
final readonly class ApprovalsController
{
    public function __construct(
        private Approvals $approvals,
        private Bookings $bookings,
        private ResourceCatalog $resources,
        private ConflictText $texts,
    ) {}

    public function index(Request $request): Response
    {
        $account = self::account($request);
        if (! $this->approvals->mayApprove($account)) {
            throw new AccessDeniedHttpException;
        }
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room->shortCode;
        }
        $equipment = [];
        foreach ($this->resources->equipment() as $piece) {
            $equipment[$piece->id] = $piece->name;
        }

        return Inertia::render('bookings/Approvals', [
            'entries' => array_map(fn (ApprovalQueueEntry $entry): array => [
                'id' => $entry->booking->id,
                'kind' => $entry->booking->kind->value,
                'title' => $entry->booking->title,
                'start' => $entry->booking->startsAt->getTimestamp(),
                'end' => $entry->booking->endsAt->getTimestamp(),
                'rooms' => array_map(static fn (int $id): string => $rooms[$id] ?? '', $entry->booking->rooms),
                'equipment' => array_map(static fn (int $id): string => $equipment[$id] ?? '', $entry->booking->equipment),
                'roomApproval' => $entry->booking->roomApproval->value,
                'equipmentApproval' => $entry->booking->equipmentApproval->value,
                'groups' => array_map(static fn (ApprovalGroup $group): string => $group->value, $entry->groups),
                'conflicts' => array_map(fn (HardConflict $conflict): string => $this->texts->conflict($conflict), $entry->conflicts),
            ], $this->approvals->queue($account)),
        ]);
    }

    public function decide(Request $request, int $booking, string $group): RedirectResponse
    {
        $account = self::account($request);
        if ($this->bookings->find($booking) === null) {
            throw new NotFoundHttpException;
        }
        $input = Validator::make($request->all(), [
            'decision' => ['required', Rule::in(['approve', 'withhold'])],
            'remark' => ['nullable', 'string'],
        ])->validate();
        $remark = $input['remark'] ?? null;
        $refusal = $this->approvals->decide($booking, ApprovalGroup::from($group), $input['decision'] === 'approve', is_string($remark) ? $remark : null, $account);
        if ($refusal?->problem === ApprovalProblem::NotPermitted) {
            throw new AccessDeniedHttpException;
        }
        if ($refusal !== null) {
            // A hard conflict names each resource and the booking that holds it (FR-BKG-021 criterion 1).
            $lines = [__($refusal->problem->message()), ...array_map(fn (HardConflict $conflict): string => $this->texts->conflict($conflict), $refusal->conflicts)];

            throw ValidationException::withMessages(["approval_{$group}" => implode(' ', $lines)]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('bookings.approval.decided')]);

        return back();
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : 0;
    }
}
