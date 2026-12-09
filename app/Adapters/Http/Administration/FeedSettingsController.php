<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Export\FeedSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * How the tenant's calendar feeds are served (INT-CAL-009, INT-CAL-018, INT-CAL-020, ADR-0102 items
 * 7, 10 and 11), kept by the tenant administrator.
 */
final readonly class FeedSettingsController
{
    public function __construct(private FeedSettings $settings) {}

    /** @return array<string, mixed> the props of the settings page */
    public function props(): array
    {
        return [
            'interval' => $this->settings->interval(),
            'tokenLimit' => $this->settings->tokenLimit(),
            'tenantLimit' => $this->settings->tenantLimit(),
            'intervalRange' => [FeedSettings::INTERVAL_MIN, FeedSettings::INTERVAL_MAX],
            'limitRange' => [FeedSettings::LIMIT_MIN, FeedSettings::LIMIT_MAX],
            'times' => array_map(fn (BookingKind $kind): array => ['kind' => $kind->value, 'times' => $this->settings->timesOf($kind->value)], BookingKind::cases()),
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [
            'interval' => ['required', 'integer', 'between:'.FeedSettings::INTERVAL_MIN.','.FeedSettings::INTERVAL_MAX],
            'limit_token' => ['required', 'integer', 'between:'.FeedSettings::LIMIT_MIN.','.FeedSettings::LIMIT_MAX],
            'limit_tenant' => ['required', 'integer', 'between:'.FeedSettings::LIMIT_MIN.','.FeedSettings::LIMIT_MAX],
        ];
        $messages = [
            'interval.*' => __('admin.feeds.interval_invalid', ['min' => (string) FeedSettings::INTERVAL_MIN, 'max' => (string) FeedSettings::INTERVAL_MAX]),
            'limit_token.*' => __('admin.feeds.limit_invalid', ['min' => (string) FeedSettings::LIMIT_MIN, 'max' => (string) FeedSettings::LIMIT_MAX]),
            'limit_tenant.*' => __('admin.feeds.limit_invalid', ['min' => (string) FeedSettings::LIMIT_MIN, 'max' => (string) FeedSettings::LIMIT_MAX]),
        ];
        $input = Validator::make($request->all(), $rules, $messages)->validate();
        $times = [];
        foreach (BookingKind::cases() as $kind) {
            $times[$kind->value] = [$request->string('start_'.$kind->value)->toString(), $request->string('end_'.$kind->value)->toString()];
        }
        if (! $this->settings->change(self::int($input['interval']), self::int($input['limit_token']), self::int($input['limit_tenant']), $times)) {
            throw ValidationException::withMessages(['times' => __('admin.feeds.times_invalid')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
