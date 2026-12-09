<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Platform\Export\ExportFiles;
use App\Platform\Export\ExportSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

/**
 * The tenant's rules for file exports (INT-EXP-021, NFR-OPS-015, ADR-0103 items 5 and 7): the row cap
 * and how many days a file made in the background is kept, beside the storage the files take.
 */
final readonly class ExportSettingsController
{
    public function __construct(private ExportSettings $settings, private ExportFiles $files) {}

    /** @return array<string, mixed> the props of the settings page */
    public function props(): array
    {
        return [
            'cap' => $this->settings->cap(),
            'days' => $this->settings->days(),
            'capRange' => [ExportSettings::CAP_MIN, ExportSettings::CAP_MAX],
            'daysRange' => [ExportSettings::DAYS_MIN, ExportSettings::DAYS_MAX],
            'bytes' => $this->files->bytes(),
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'cap' => ['required', 'integer', 'between:'.ExportSettings::CAP_MIN.','.ExportSettings::CAP_MAX],
            'days' => ['required', 'integer', 'between:'.ExportSettings::DAYS_MIN.','.ExportSettings::DAYS_MAX],
        ], [
            'cap.*' => __('admin.exports.cap_invalid', ['min' => (string) ExportSettings::CAP_MIN, 'max' => (string) ExportSettings::CAP_MAX]),
            'days.*' => __('admin.exports.days_invalid', ['min' => (string) ExportSettings::DAYS_MIN, 'max' => (string) ExportSettings::DAYS_MAX]),
        ])->validate();
        $this->settings->change(is_numeric($input['cap']) ? (int) $input['cap'] : 0, is_numeric($input['days']) ? (int) $input['days'] : 0);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
