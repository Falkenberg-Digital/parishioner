<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Accounts\Contracts\StartPage;
use App\Modules\Accounts\Contracts\StartPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The tenant's default view, for holders of administer tenant (FR-USR-016 criterion 3, ADR-0097 item 2). */
final readonly class DefaultStartPageController
{
    public function __construct(private StartPages $pages) {}

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'default_start_page' => ['required', 'string', Rule::enum(StartPage::class)],
        ])->validate();
        $this->pages->setTenantDefault(StartPage::from(is_string($input['default_start_page']) ? $input['default_start_page'] : ''));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
