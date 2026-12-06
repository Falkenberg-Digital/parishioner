<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishProblem;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\Accounts\Contracts\RegionSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The tenant's parishes and regions for holders of administer tenant (FR-ADM-003, ADR-0039): add,
 * rename, group into regions, reorder, deactivate and reactivate. Every change is audited by the
 * Accounts module.
 */
final readonly class ParishesController
{
    public function __construct(private Parishes $parishes) {}

    public function index(): Response
    {
        return Inertia::render('admin/Parishes', [
            'parishes' => array_map(static fn (ParishSummary $parish): array => [
                'id' => $parish->id,
                'name' => $parish->name,
                'shortCode' => $parish->shortCode,
                'active' => $parish->active,
                'region' => $parish->regionId,
            ], $this->parishes->all()),
            'regions' => array_map(static fn (RegionSummary $region): array => [
                'id' => $region->id,
                'name' => $region->name,
                'active' => $region->active,
            ], $this->parishes->regions()),
            'limits' => ['name' => Parishes::NAME_LENGTH, 'shortCode' => Parishes::SHORT_CODE_LENGTH],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validate($request, [
            'name' => ['required', 'string'],
            'short_code' => ['required', 'string'],
            'region' => ['nullable', 'integer'],
        ]);
        $added = $this->parishes->add(self::text($input['name']), self::text($input['short_code']), self::id($input['region'] ?? null));
        self::refuse($added instanceof ParishProblem ? $added : null, ['short_code_taken' => 'short_code', 'invalid_short_code' => 'short_code', 'unknown_region' => 'region']);

        return $this->done('admin.parishes.added');
    }

    public function update(Request $request, int $parish): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string'], 'region' => ['nullable', 'integer']]);
        self::refuse($this->found(fn (): ?ParishProblem => $this->parishes->change($parish, self::text($input['name']), self::id($input['region'] ?? null))), ['unknown_region' => 'region']);

        return $this->done('admin.parishes.saved');
    }

    public function activate(Request $request, int $parish): RedirectResponse
    {
        $active = $this->validate($request, ['active' => ['required', 'boolean']])['active'];
        self::refuse($this->found(fn (): ?ParishProblem => $this->parishes->setActive($parish, (bool) $active)), [], 'active');

        return $this->done('admin.parishes.saved');
    }

    public function move(Request $request, int $parish): RedirectResponse
    {
        $step = self::step($this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step']);
        $this->found(function () use ($parish, $step): null {
            $this->parishes->move($parish, $step);

            return null;
        });

        return to_route('admin.parishes.index');
    }

    public function storeRegion(Request $request): RedirectResponse
    {
        $name = $this->validate($request, ['region_name' => ['required', 'string']])['region_name'];
        $added = $this->parishes->addRegion(self::text($name));
        self::refuse($added instanceof ParishProblem ? $added : null, [], 'region_name');

        return $this->done('admin.parishes.region_added');
    }

    public function updateRegion(Request $request, int $region): RedirectResponse
    {
        $name = $this->validate($request, ['region_name' => ['required', 'string']])['region_name'];
        self::refuse($this->found(fn (): ?ParishProblem => $this->parishes->renameRegion($region, self::text($name))), [], 'region_name');

        return $this->done('admin.parishes.saved');
    }

    public function activateRegion(Request $request, int $region): RedirectResponse
    {
        $active = $this->validate($request, ['active' => ['required', 'boolean']])['active'];
        $this->found(function () use ($region, $active): null {
            $this->parishes->setRegionActive($region, (bool) $active);

            return null;
        });

        return $this->done('admin.parishes.saved');
    }

    public function moveRegion(Request $request, int $region): RedirectResponse
    {
        $step = self::step($this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step']);
        $this->found(function () use ($region, $step): null {
            $this->parishes->moveRegion($region, $step);

            return null;
        });

        return to_route('admin.parishes.index');
    }

    /**
     * @param  array<string, list<string>>  $rules
     * @return array<mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /**
     * Runs a change of a parish or region; one that does not exist is not found.
     *
     * @param  callable(): ?ParishProblem  $change
     */
    private function found(callable $change): ?ParishProblem
    {
        try {
            return $change();
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * Turns a refusal into a validation error on the field it belongs to (NFR-SEC-026 criterion 3).
     *
     * @param  array<string, string>  $fields  the problem's value to its field
     */
    private static function refuse(?ParishProblem $problem, array $fields, string $default = 'name'): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages([$fields[$problem->value] ?? $default => __($problem->message())]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.parishes.index');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function id(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function step(mixed $value): int
    {
        return is_numeric($value) && (int) $value === -1 ? -1 : 1;
    }
}
