<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Contracts\StartPage;
use App\Modules\Accounts\Contracts\StartPages;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use Illuminate\Support\Facades\DB;

/** The start page in the account table and the tenant's default view in its settings (ADR-0097 items 1 and 2). */
final readonly class StartPageSettings implements StartPages
{
    public const string TENANT_DEFAULT = 'start.default';

    public function __construct(private TenantSettings $settings, private AuditTrail $audit) {}

    public function of(int $account): StartPage
    {
        $value = Account::query()->whereKey($account)->value('start_page');

        return StartPage::tryFrom(is_string($value) ? $value : '') ?? StartPage::Default;
    }

    public function choose(int $account, StartPage $page): void
    {
        DB::transaction(function () use ($account, $page): void {
            $previous = $this->of($account);
            if ($previous !== $page && Account::query()->whereKey($account)->update(['start_page' => $page->value]) === 1) {
                $this->audit->record('accounts.start_page_changed', 'account', $account, ['start_page' => $previous->value], ['start_page' => $page->value]);
            }
        });
    }

    public function tenantDefault(): StartPage
    {
        return StartPage::tryFrom($this->settings->get(self::TENANT_DEFAULT) ?? '') ?? StartPage::Default;
    }

    public function setTenantDefault(StartPage $page): void
    {
        $this->settings->put(self::TENANT_DEFAULT, $page->value);
    }

    public function landing(int $account): StartPage
    {
        $own = $this->of($account);

        return $own === StartPage::Default ? $this->tenantDefault() : $own;
    }
}
