<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Settings;

use App\Platform\Localisation\Regional;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Tenancy\CurrentTenant;

/**
 * The current tenant's languages and regional formats (ADR-0038 item 1), in one query; without a
 * tenant, the defaults.
 */
final readonly class RegionalSettings implements Regional
{
    public function __construct(private TenantSettings $settings, private CurrentTenant $tenants) {}

    public function current(): RegionalPreferences
    {
        $values = $this->tenants->find() === null ? [] : $this->settings->many(RegionalPreferences::KEYS);

        return RegionalPreferences::from($values, self::shipped());
    }

    /**
     * Stores the values that changed; each change is audited by the settings.
     *
     * @param  array<string, string>  $values  by the keys of `RegionalPreferences`
     */
    public function save(array $values): void
    {
        foreach (array_intersect_key($values, array_flip(RegionalPreferences::KEYS)) as $key => $value) {
            $this->settings->put($key, $value);
        }
    }

    /** @return list<string> */
    public static function shipped(): array
    {
        return array_values(array_filter(config()->array('locales.shipped'), is_string(...)));
    }
}
