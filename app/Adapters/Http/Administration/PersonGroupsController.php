<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\Directory\GroupNames;
use App\Adapters\Http\SignedIn;
use App\Modules\People\Contracts\GroupProblem;
use App\Modules\People\Contracts\PersonGroup;
use App\Modules\People\Contracts\PersonGroups;
use App\Modules\People\Contracts\TemplateEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The person groups of the directory and the template of new parishes, for holders of administer
 * tenant (FR-DIR-009 to FR-DIR-012, FR-ADM-024, ADR-0092 item 3): add, rename, move under another
 * group, reorder, deactivate and remove. Every change is audited by the People module.
 */
final readonly class PersonGroupsController
{
    public function __construct(private PersonGroups $groups, private GroupNames $names) {}

    public function index(): Response
    {
        $groups = $this->groups->all();
        $names = $this->names->of($groups);

        return Inertia::render('admin/PersonGroups', [
            'groups' => array_map(static fn (PersonGroup $group): array => [
                'id' => $group->id,
                'name' => $names[$group->id],
                'parent' => $group->parent,
                'parish' => $group->parish,
                'active' => $group->active,
                'members' => $group->members,
                'children' => $group->children,
            ], $groups),
            'template' => array_map(static fn (TemplateEntry $entry): array => [
                'id' => $entry->id,
                'name' => GroupNames::shown($entry->name, $entry->shipped),
            ], $this->groups->template()),
            'parishes' => $this->names->parishes(),
            'limits' => ['name' => PersonGroups::NAME_LENGTH],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string'], 'parent' => ['nullable', 'integer'], 'parish' => ['nullable', 'integer']]);
        $added = $this->groups->add(self::text($input['name']), self::id($input['parent'] ?? null), self::id($input['parish'] ?? null), SignedIn::account($request));
        self::refuse($added instanceof GroupProblem ? $added : null);

        return $this->done('person_groups.added');
    }

    public function update(Request $request, int $group): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string'], 'parent' => ['nullable', 'integer']]);
        self::refuse($this->found(fn (): ?GroupProblem => $this->groups->change($group, self::text($input['name']), self::id($input['parent'] ?? null), SignedIn::account($request))));

        return $this->done('person_groups.saved');
    }

    public function activate(Request $request, int $group): RedirectResponse
    {
        $active = $this->validate($request, ['active' => ['required', 'boolean']])['active'];
        $this->found(function () use ($request, $group, $active): null {
            $this->groups->setActive($group, (bool) $active, SignedIn::account($request));

            return null;
        });

        return $this->done('person_groups.saved');
    }

    public function move(Request $request, int $group): RedirectResponse
    {
        $step = self::step($this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step']);
        $this->found(function () use ($request, $group, $step): null {
            $this->groups->move($group, $step, SignedIn::account($request));

            return null;
        });

        return to_route('admin.person-groups.index');
    }

    public function destroy(Request $request, int $group): RedirectResponse
    {
        self::refuse($this->found(fn (): ?GroupProblem => $this->groups->remove($group, SignedIn::account($request))));

        return $this->done('person_groups.removed');
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $name = $this->validate($request, ['template_name' => ['required', 'string']])['template_name'];
        $added = $this->groups->addToTemplate(self::text($name), SignedIn::account($request));
        self::refuse($added instanceof GroupProblem ? $added : null, 'template_name');

        return $this->done('person_groups.saved');
    }

    public function updateTemplate(Request $request, int $entry): RedirectResponse
    {
        $name = $this->validate($request, ['template_name' => ['required', 'string']])['template_name'];
        self::refuse($this->found(fn (): ?GroupProblem => $this->groups->renameInTemplate($entry, self::text($name), SignedIn::account($request))), 'template_name');

        return $this->done('person_groups.saved');
    }

    public function moveTemplate(Request $request, int $entry): RedirectResponse
    {
        $step = self::step($this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step']);
        $this->found(function () use ($request, $entry, $step): null {
            $this->groups->moveInTemplate($entry, $step, SignedIn::account($request));

            return null;
        });

        return to_route('admin.person-groups.index');
    }

    public function destroyTemplate(Request $request, int $entry): RedirectResponse
    {
        $this->found(function () use ($request, $entry): null {
            $this->groups->removeFromTemplate($entry, SignedIn::account($request));

            return null;
        });

        return $this->done('person_groups.saved');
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
     * Runs a change of a group or template entry; one that does not exist is not found.
     *
     * @param  callable(): ?GroupProblem  $change
     */
    private function found(callable $change): ?GroupProblem
    {
        try {
            return $change();
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
    }

    /** Turns a refusal into a validation error on the field it belongs to. */
    private static function refuse(?GroupProblem $problem, string $field = 'name'): void
    {
        if ($problem !== null) {
            $field = match ($problem) {
                GroupProblem::UnknownParent, GroupProblem::OwnAncestor, GroupProblem::OtherParish => 'parent',
                GroupProblem::UnknownParish => 'parish',
                default => $field,
            };
            throw ValidationException::withMessages([$field => __($problem->message())]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.person-groups.index');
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
