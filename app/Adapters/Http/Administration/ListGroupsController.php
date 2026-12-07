<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\TranslatedNames;
use App\Modules\Lists\Contracts\ListGroup;
use App\Modules\Lists\Contracts\ListGroupDefault;
use App\Modules\Lists\Contracts\ListGroupProblem;
use App\Modules\Lists\Contracts\ListGroups;
use App\Platform\Localisation\Regional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The tenant's list groups for holders of administer tenant (FR-ADM-020, ADR-0076 item 10): add,
 * rename with names per language, reorder, deactivate and reactivate. Every change is audited by the
 * Lists module.
 */
final readonly class ListGroupsController
{
    private const string TYPE = 'list_group';

    public function __construct(private ListGroups $groups, private TranslatedNames $names, private Regional $regional) {}

    public function index(): Response
    {
        $groups = $this->groups->groups();
        $entered = [];
        foreach ($groups as $group) {
            $entered[$group->id] = $group->name;
        }
        $translations = $this->names->shown(self::TYPE, $entered);

        return Inertia::render('admin/ListGroups', [
            'groups' => array_map(fn (ListGroup $group): array => [
                'id' => $group->id,
                'name' => $this->names->resolve(self::TYPE, $group->id, $group->name, self::shipped($group))['text'],
                'original' => $group->name ?? self::shipped($group),
                'translations' => $translations[$group->id],
                'active' => $group->active,
                // The group for lists without a group stays active (FR-LST-025).
                'ungrouped' => $group->default === ListGroupDefault::Other,
            ], $groups),
            'limits' => ['name' => ListGroups::NAME_LENGTH],
            'locales' => $this->regional->current()->enabled,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = self::text($this->validate($request, ['name' => ['required', 'string']])['name']);
        $added = $this->groups->add($name);
        self::refuse($added instanceof ListGroupProblem ? $added : null);
        if (is_int($added)) {
            // The optional names per language are saved right after the group exists (ADR-0066).
            $this->names->save($request, self::TYPE, $added, trim($name), []);
        }

        return $this->done('list_groups.added');
    }

    public function update(Request $request, int $group): RedirectResponse
    {
        $name = self::text($this->validate($request, ['name' => ['required', 'string']])['name']);
        $stored = $this->find($group);
        $before = $this->names->stored(self::TYPE, $group, $stored->name);
        // The Name field holds the name as the editor reads it (ADR-0062).
        $entered = $this->names->entered($request, self::TYPE, $group, $stored->name, self::shipped($stored), $name);
        if ($entered !== null) {
            self::refuse($this->groups->rename($group, $entered));
        }
        $this->names->save($request, self::TYPE, $group, $this->find($group)->name, $before);

        return $this->done('list_groups.saved');
    }

    public function activate(Request $request, int $group): RedirectResponse
    {
        $active = $this->validate($request, ['active' => ['required', 'boolean']])['active'];
        $this->find($group);
        self::refuse($this->groups->setActive($group, (bool) $active));

        return $this->done('list_groups.saved');
    }

    public function move(Request $request, int $group): RedirectResponse
    {
        $step = $this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step'];
        try {
            $this->groups->move($group, is_numeric($step) && (int) $step === -1 ? -1 : 1);
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }

        return to_route('admin.list-groups.index');
    }

    /** The group, or not found. */
    private function find(int $id): ListGroup
    {
        foreach ($this->groups->groups() as $group) {
            if ($group->id === $id) {
                return $group;
            }
        }
        throw new NotFoundHttpException;
    }

    /** The text of a shipped group in the reader's language; empty for a group of the tenant. */
    private static function shipped(ListGroup $group): string
    {
        $text = $group->default === null ? '' : __('list_groups.default.'.$group->default->value);

        return is_string($text) ? $text : '';
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     * @return array<mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /** Turns a refusal into a validation error on the field it concerns (NFR-SEC-026 criterion 3). */
    private static function refuse(?ListGroupProblem $problem): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem === ListGroupProblem::Needed ? 'active' : 'name' => __($problem->message())]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.list-groups.index');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
