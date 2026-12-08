<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Platform\Publication\PublicAccess;
use App\Platform\Publication\WebsiteEndpoint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The publishing settings of the tenant, for holders of administer tenant: whether room approval is
 * required before a booking is published on the website (FR-ADM-028, ADR-0098 item 9) and the
 * number of home-page slots (FR-ADM-027, ADR-0099 item 7), and who may read the public output and how
 * often (INT-WEB-012, INT-WEB-013, NFR-TEN-006, ADR-0100 items 9 and 10), and where change notices
 * go and what signs them (FR-PUB-060, INT-WEB-002, ADR-0100 item 12).
 */
final readonly class PublishingSettingsController
{
    public function __construct(private WebPublication $publication, private NewsPosts $posts, private PublicAccess $access, private WebsiteEndpoint $endpoint) {}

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

    /** One origin a line; a line that is not an origin is refused, naming it. */
    public function output(Request $request): RedirectResponse
    {
        $limit = ['required', 'integer', 'between:'.PublicAccess::LIMIT_MIN.','.PublicAccess::LIMIT_MAX];
        $input = Validator::make($request->all(), ['origins' => ['nullable', 'string', 'max:4000'], 'limit_client' => $limit, 'limit_tenant' => $limit])->validate();
        $lines = array_values(array_filter(array_map(trim(...), self::lines($input['origins'] ?? null)), static fn (string $line): bool => $line !== ''));
        if (count($lines) > PublicAccess::ORIGINS) {
            throw ValidationException::withMessages(['origins' => __('admin.public_output.too_many', ['count' => PublicAccess::ORIGINS])]);
        }
        $refused = $this->access->change($lines, self::number($input['limit_client']), self::number($input['limit_tenant']));
        if ($refused !== null) {
            throw ValidationException::withMessages(['origins' => __('admin.public_output.not_an_origin', ['origin' => $refused])]);
        }

        return $this->saved();
    }

    /** The HTTPS address that receives change notices; empty stops them. */
    public function website(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), ['address' => ['nullable', 'string', 'max:'.WebsiteEndpoint::ADDRESS_LENGTH]])->validate();
        if (! $this->endpoint->setAddress(is_string($input['address'] ?? null) ? $input['address'] : null)) {
            throw ValidationException::withMessages(['address' => __('admin.website.address_not_https')]);
        }

        return $this->saved();
    }

    /** A new signing key, shown once on the next page and never again. */
    public function key(Request $request): RedirectResponse
    {
        $account = $request->user()?->getAuthIdentifier();
        Inertia::flash('websiteKey', $this->endpoint->newKey(is_int($account) ? $account : null));

        return $this->saved();
    }

    /** @return list<string> */
    private static function lines(mixed $value): array
    {
        $lines = is_string($value) ? preg_split('/\R/', $value) : [];

        return $lines === false ? [] : $lines;
    }

    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function saved(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
