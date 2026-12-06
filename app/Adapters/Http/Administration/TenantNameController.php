<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Platform\Infrastructure\Settings\TenantName;
use App\Platform\Tenancy\TenantNames;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The tenant's display name for holders of administer tenant (NFR-TEN-012, ADR-0041 item 1). */
final readonly class TenantNameController
{
    public function __construct(private TenantName $name) {}

    public function update(Request $request): RedirectResponse
    {
        $name = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:'.(TenantNames::LENGTH * 4)],
        ])->validate()['name'];
        if (! $this->name->save(is_string($name) ? $name : '')) {
            throw ValidationException::withMessages(['name' => __('admin.settings.name_invalid', ['max' => TenantNames::LENGTH])]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
