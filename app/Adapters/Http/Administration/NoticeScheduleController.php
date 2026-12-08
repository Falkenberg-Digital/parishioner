<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Communication\Contracts\NoticeProblem;
use App\Modules\Communication\Contracts\NoticeSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The time of the daily digest and the age after which notices are removed, for holders of administer tenant (FR-NTF-010, FR-NTF-017, ADR-0096 items 8 and 11). */
final readonly class NoticeScheduleController
{
    public function __construct(private NoticeSchedule $schedule) {}

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'digest_time' => ['required', 'string', 'date_format:H:i'],
            'max_age' => ['nullable', 'integer', 'between:1,'.NoticeSchedule::MAX_AGE],
        ])->validate();
        $time = is_string($input['digest_time']) ? $input['digest_time'] : '';
        $age = is_numeric($input['max_age'] ?? null) ? (int) $input['max_age'] : null;
        $id = $request->user()?->getAuthIdentifier();
        $problem = $this->schedule->save($time, $age, is_numeric($id) ? (int) $id : 0);
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem === NoticeProblem::InvalidAge ? 'max_age' : 'digest_time' => __($problem->message())]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
