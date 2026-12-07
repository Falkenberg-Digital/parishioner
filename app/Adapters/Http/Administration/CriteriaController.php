<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\CriterionLabels;
use App\Adapters\Http\TranslatedNames;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Localisation\Regional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The tenant's criteria catalog for holders of administer tenant (FR-SRC-012, FR-ADM-019,
 * ADR-0076): label an entry per language, narrow its operators and booking kinds, deactivate and
 * reactivate it. Every change is audited by the Lists module.
 */
final readonly class CriteriaController
{
    public function __construct(
        private CriteriaCatalog $catalog,
        private CriterionLabels $labels,
        private TranslatedNames $names,
        private Regional $regional,
    ) {}

    public function index(): Response
    {
        $entries = $this->catalog->entries();
        $translations = $this->names->shown(CriterionLabels::TYPE, array_fill_keys(array_map(static fn (Criterion $entry): int => $entry->id, $entries), null), CriterionLabels::FIELD);
        $sections = [];
        foreach ($entries as $entry) {
            $sections[$entry->section] = true;
        }

        return Inertia::render('admin/Criteria', [
            'criteria' => array_map(fn (Criterion $entry): array => [
                'id' => $entry->id,
                'name' => $entry->name,
                'label' => $this->labels->of($entry),
                'shipped' => CriterionLabels::shipped($entry),
                'translations' => $translations[$entry->id],
                'section' => $entry->section,
                'type' => $entry->type->value,
                'operators' => self::values($entry->operators),
                'allOperators' => self::values($entry->type->operators()),
                'kinds' => self::values($entry->kinds),
                'shippedKinds' => self::values($entry->shippedKinds),
                'active' => $entry->active,
            ], $entries),
            'sections' => array_keys($sections),
            'limits' => ['label' => CriteriaCatalog::LABEL_LENGTH],
            'locales' => $this->regional->current()->enabled,
        ]);
    }

    public function update(Request $request, int $criterion): RedirectResponse
    {
        $input = Validator::make($request->all(), [
            'operators' => ['nullable', 'array'],
            'operators.*' => ['string'],
            'kinds' => ['nullable', 'array'],
            'kinds.*' => ['string'],
        ])->validate();
        $this->find($criterion);
        $before = $this->names->stored(CriterionLabels::TYPE, $criterion, null, CriterionLabels::FIELD);
        $problem = $this->catalog->change($criterion, self::strings($input['operators'] ?? null), self::strings($input['kinds'] ?? null));
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem->field() => __($problem->message())]);
        }
        $this->names->save($request, CriterionLabels::TYPE, $criterion, null, $before, CriterionLabels::FIELD);

        return $this->done();
    }

    public function activate(Request $request, int $criterion): RedirectResponse
    {
        $active = Validator::make($request->all(), ['active' => ['required', 'boolean']])->validate()['active'];
        $this->find($criterion);
        $this->catalog->setActive($criterion, (bool) $active);

        return $this->done();
    }

    /** The entry, or not found. */
    private function find(int $id): Criterion
    {
        foreach ($this->catalog->entries() as $entry) {
            if ($entry->id === $id) {
                return $entry;
            }
        }
        throw new NotFoundHttpException;
    }

    private function done(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('criteria.saved')]);

        return to_route('admin.criteria.index');
    }

    /**
     * @param  list<Operator|BookingKind>  $cases
     * @return list<string>
     */
    private static function values(array $cases): array
    {
        return array_map(static fn (Operator|BookingKind $case): string => $case->value, $cases);
    }

    /** @return list<string> */
    private static function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }
}
