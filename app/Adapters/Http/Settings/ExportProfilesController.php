<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\ExportProfile;
use App\Modules\Accounts\Contracts\ExportProfiles;
use App\Modules\Accounts\Contracts\FeedFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The account's own export profiles (FR-USR-018, FR-USR-019, INT-CAL-010, ADR-0102 item 1): a name,
 * the calendar feed format, and whether it is the account's default.
 */
final readonly class ExportProfilesController
{
    public function __construct(private ExportProfiles $profiles) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/ExportProfiles', [
            'profiles' => array_map(static fn (ExportProfile $profile): array => [
                'id' => $profile->id, 'name' => $profile->name, 'format' => $profile->feedFormat->value, 'isDefault' => $profile->isDefault,
            ], $this->profiles->of(SignedIn::account($request))),
            'formats' => array_map(static fn (FeedFormat $format): string => $format->value, FeedFormat::cases()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$name, $format, $default] = $this->input($request);
        if ($this->profiles->add(SignedIn::account($request), $name, $format, $default) === null) {
            throw ValidationException::withMessages(['name' => __('export_profiles.name_taken')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('export_profiles.saved')]);

        return to_route('export-profiles.edit');
    }

    public function update(Request $request, int $profile): RedirectResponse
    {
        [$name, $format, $default] = $this->input($request);
        if (! $this->profiles->change(SignedIn::account($request), $profile, $name, $format, $default)) {
            throw ValidationException::withMessages(['name' => __('export_profiles.name_taken')]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('export_profiles.saved')]);

        return to_route('export-profiles.edit');
    }

    public function destroy(Request $request, int $profile): RedirectResponse
    {
        if ($this->profiles->delete(SignedIn::account($request), $profile)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('export_profiles.deleted')]);
        }

        return to_route('export-profiles.edit');
    }

    /** @return array{string, FeedFormat, bool} */
    private function input(Request $request): array
    {
        $input = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:'.ExportProfiles::NAME_LENGTH],
            'format' => ['required', Rule::enum(FeedFormat::class)],
            'default' => ['boolean'],
        ], [
            'name.*' => __('export_profiles.name_required', ['max' => (string) ExportProfiles::NAME_LENGTH]),
        ])->validate();

        return [trim(is_string($input['name']) ? $input['name'] : ''), FeedFormat::from(is_string($input['format']) ? $input['format'] : ''), (bool) ($input['default'] ?? false)];
    }
}
