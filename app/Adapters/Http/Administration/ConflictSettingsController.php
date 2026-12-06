<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Scheduling\Contracts\BookingConflicts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

/** The days a resolved conflict is found by the booking list, for holders of administer tenant (FR-BKG-035 criterion 4, ADR-0069 item 6). */
final readonly class ConflictSettingsController
{
    public function __construct(private BookingConflicts $conflicts) {}

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'period_days' => ['required', 'integer', 'between:'.BookingConflicts::PERIOD_MIN.','.BookingConflicts::PERIOD_MAX],
        ])->validate();
        $this->conflicts->setPeriod(is_numeric($input['period_days']) ? (int) $input['period_days'] : 0);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
