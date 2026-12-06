<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Scheduling\Contracts\BookingDocuments;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\UploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The tenant's permitted upload types and size limits, for holders of administer tenant (NFR-SEC-029, NFR-SEC-030, ADR-0053). */
final readonly class UploadSettingsController
{
    public function __construct(private BookingDocuments $documents) {}

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['string', Rule::enum(DocumentType::class)],
            'file_megabytes' => ['required', 'integer', 'between:'.BookingDocuments::FILE_MEGABYTES_MIN.','.BookingDocuments::FILE_MEGABYTES_MAX],
            'tenant_megabytes' => ['required', 'integer', 'between:'.BookingDocuments::TENANT_MEGABYTES_MIN.','.BookingDocuments::TENANT_MEGABYTES_MAX],
        ], [
            'types.required' => __('admin.uploads.types_required'),
            'types.min' => __('admin.uploads.types_required'),
        ])->validate();
        $types = is_array($input['types']) ? $input['types'] : [];
        $this->documents->setLimits(new UploadLimits(
            array_values(array_map(static fn (mixed $type): DocumentType => DocumentType::from(is_string($type) ? $type : ''), $types)),
            is_numeric($input['file_megabytes']) ? (int) $input['file_megabytes'] : 0,
            is_numeric($input['tenant_megabytes']) ? (int) $input['tenant_megabytes'] : 0,
        ));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
