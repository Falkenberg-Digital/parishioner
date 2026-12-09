<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Settings;

/**
 * The optional modules a tenant has switched on (FR-REG-001, ADR-0014, ADR-0104 item 1): one setting
 * `modules.<name>` per module, `on` or `off`, and off while it was never written. Every module may
 * ask, so none of them needs to use the optional module itself.
 */
final readonly class OptionalModules
{
    public const string REGISTRATION = 'registration';

    /** The optional modules a tenant can switch, in the order they are offered. */
    public const array ALL = [self::REGISTRATION];

    private const string ON = 'on';

    private const string OFF = 'off';

    public function __construct(private TenantSettings $settings) {}

    /** @return list<string> the modules switched on, in the order of ALL */
    public function enabled(): array
    {
        $values = $this->settings->many(array_map(self::key(...), self::ALL));

        $enabled = [];
        foreach (self::ALL as $module) {
            if ($values[self::key($module)] === self::ON) {
                $enabled[] = $module;
            }
        }

        return $enabled;
    }

    public function isEnabled(string $module): bool
    {
        return in_array($module, self::ALL, true) && $this->settings->get(self::key($module)) === self::ON;
    }

    /** Switches a module on or off; the change is audited as every setting. */
    public function set(string $module, bool $on): void
    {
        if (! in_array($module, self::ALL, true)) {
            throw new \InvalidArgumentException('Unknown optional module.');
        }
        $this->settings->put(self::key($module), $on ? self::ON : self::OFF);
    }

    private static function key(string $module): string
    {
        return 'modules.'.$module;
    }
}
