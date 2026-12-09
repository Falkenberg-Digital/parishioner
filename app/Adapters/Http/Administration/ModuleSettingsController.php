<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Platform\Infrastructure\Settings\OptionalModules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

/** The optional modules of the tenant, switched by holders of administer tenant (FR-REG-001, ADR-0104 item 1). */
final readonly class ModuleSettingsController
{
    public function __construct(private OptionalModules $modules) {}

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (OptionalModules::ALL as $module) {
            $rules[$module] = ['required', 'boolean'];
        }
        $input = Validator::make($request->all(), $rules)->validate();
        foreach (OptionalModules::ALL as $module) {
            $this->modules->set($module, (bool) $input[$module]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.settings.saved')]);

        return to_route('admin.settings.edit');
    }

    /** @return list<array{name: string, on: bool}> */
    public function props(): array
    {
        $enabled = $this->modules->enabled();

        return array_map(static fn (string $module): array => ['name' => $module, 'on' => in_array($module, $enabled, true)], OptionalModules::ALL);
    }
}
