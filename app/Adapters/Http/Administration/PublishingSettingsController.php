<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Scheduling\Contracts\WebPublication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The publishing settings of the tenant, for holders of administer tenant: whether room approval is
 * required before a booking is published on the website (FR-ADM-028, ADR-0098 item 9) and the
 * number of home-page slots (FR-ADM-027, ADR-0099 item 7).
 */
final readonly class PublishingSettingsController
{
    public function __construct(private WebPublication $publication, private NewsPosts $posts) {}

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), ['room_approval' => ['required', 'boolean']])->validate();
        $this->publication->setRequiresRoomApproval((bool) $input['room_approval']);

        return $this->saved();
    }

    /** Lowering the count below a fixed position is refused, naming the posts (FR-ADM-027 criterion 3). */
    public function slots(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), ['home_slots' => ['required', 'integer', 'between:'.NewsPosts::MIN_SLOTS.','.NewsPosts::MAX_SLOTS]])->validate();
        $count = is_numeric($input['home_slots']) ? (int) $input['home_slots'] : NewsPosts::DEFAULT_SLOTS;
        $holding = $this->posts->setSlotCount($count);
        if ($holding !== []) {
            throw ValidationException::withMessages(['home_slots' => __('admin.publishing.slots_held', [
                'posts' => implode(', ', array_map(static fn (NewsPost $post): string => '«'.$post->title.'» ('.$post->fixedPosition.')', $holding)),
            ])]);
        }

        return $this->saved();
    }

    private function saved(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
