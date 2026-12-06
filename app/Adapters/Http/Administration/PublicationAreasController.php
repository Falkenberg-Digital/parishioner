<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\CatalogNames;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The tenant's publication areas for holders of administer tenant (FR-ADM-016, FR-ADM-017,
 * ADR-0063): add under a layer and, optionally, under an area of that layer, rename, reorder,
 * deactivate and reactivate. Every change is audited by the Scheduling module.
 */
final readonly class PublicationAreasController
{
    public function __construct(private BookingCatalogs $catalogs, private CatalogNames $names) {}

    public function index(): Response
    {
        $entries = $this->catalogs->entries(CatalogKind::PublicationArea);
        $names = [];
        foreach ($entries as $entry) {
            $names[$entry->id] = $this->names->of($entry);
        }

        return Inertia::render('admin/PublicationAreas', [
            'areas' => array_map(static fn (CatalogEntry $entry): array => [
                'id' => $entry->id,
                'name' => $names[$entry->id],
                'layer' => $entry->layer?->value,
                'parent' => $entry->parent === null ? null : ($names[$entry->parent] ?? null),
                'active' => $entry->active,
            ], $entries),
            'parents' => array_values(array_map(static fn (CatalogEntry $entry): array => [
                'id' => $entry->id,
                'name' => $names[$entry->id],
                'layer' => $entry->layer?->value,
            ], array_filter($entries, static fn (CatalogEntry $entry): bool => $entry->active && $entry->parent === null))),
            'layers' => array_map(static fn (AreaLayer $layer): string => $layer->value, AreaLayer::cases()),
            'limits' => ['name' => BookingCatalogs::NAME_LENGTH],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validate($request, [
            'name' => ['required', 'string'],
            'layer' => ['required', 'string', Rule::enum(AreaLayer::class)],
            'parent' => ['nullable', 'integer'],
        ]);
        $parent = is_numeric($input['parent'] ?? null) ? (int) $input['parent'] : null;
        $added = $this->catalogs->addArea(self::text($input['name']), AreaLayer::from(self::text($input['layer'])), $parent);
        self::refuse($added instanceof CatalogProblem ? $added : null);

        return $this->done('catalogs.added');
    }

    public function update(Request $request, int $area): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        self::refuse($this->found(fn (): ?CatalogProblem => $this->catalogs->rename(CatalogKind::PublicationArea, $area, self::text($input['name']))));

        return $this->done('catalogs.saved');
    }

    public function activate(Request $request, int $area): RedirectResponse
    {
        $active = $this->validate($request, ['active' => ['required', 'boolean']])['active'];
        self::refuse($this->found(fn (): ?CatalogProblem => $this->catalogs->setActive(CatalogKind::PublicationArea, $area, (bool) $active)));

        return $this->done('catalogs.saved');
    }

    public function move(Request $request, int $area): RedirectResponse
    {
        $step = $this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step'];
        $this->found(function () use ($area, $step): null {
            $this->catalogs->move(CatalogKind::PublicationArea, $area, is_numeric($step) && (int) $step === -1 ? -1 : 1);

            return null;
        });

        return to_route('admin.publication-areas.index');
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     * @return array<mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /**
     * Runs a change of an area; one that does not exist is not found.
     *
     * @param  callable(): ?CatalogProblem  $change
     */
    private function found(callable $change): ?CatalogProblem
    {
        try {
            return $change();
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
    }

    /** Turns a refusal into a validation error on the field it concerns (NFR-SEC-026 criterion 3). */
    private static function refuse(?CatalogProblem $problem): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem === CatalogProblem::InvalidParent ? 'parent' : 'name' => __($problem->message())]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.publication-areas.index');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
