<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Scheduling\Contracts\WebPublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

/** Whether room approval is required before a booking is published on the website, for holders of administer tenant (FR-ADM-028, ADR-0098 item 9). */
final readonly class PublishingSettingsController
{
    public function __construct(private WebPublication $publication) {}

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), ['room_approval' => ['required', 'boolean']])->validate();
        $this->publication->setRequiresRoomApproval((bool) $input['room_approval']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
