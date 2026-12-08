<?php

declare(strict_types=1);

namespace App\Adapters\Http\Settings;

use App\Modules\Accounts\Contracts\StartPage;
use App\Modules\Accounts\Contracts\StartPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The account's start page (FR-USR-016, ADR-0097 item 5): one of the seven views, saved with the account. */
final readonly class StartPageController
{
    public function __construct(private StartPages $pages) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/StartPage', [
            'choice' => $this->pages->of(self::account($request))->value,
            'choices' => array_map(static fn (StartPage $page): string => $page->value, StartPage::cases()),
            'tenantDefault' => $this->pages->tenantDefault()->value,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'start_page' => ['required', 'string', Rule::enum(StartPage::class)],
        ])->validate();
        $this->pages->choose(self::account($request), StartPage::from(is_string($input['start_page']) ? $input['start_page'] : ''));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('start_page.saved')]);

        return to_route('start-page.edit');
    }

    private static function account(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : throw new NotFoundHttpException;
    }
}
