<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\SetupEntry;
use App\Modules\People\Contracts\SetupKind;
use App\Modules\People\Contracts\SetupProblem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The staff groups with their members and keepers, and the absence types, for holders of administer
 * tenant (FR-ABS-003 to FR-ABS-007, FR-ADM-022, FR-ADM-023, ADR-0093 items 1 to 3 and 5): add,
 * rename, reorder, deactivate and remove. Every change is audited by the People module.
 */
final readonly class StaffGroupsController
{
    public function __construct(private AbsenceSetup $setup, private People $people, private Accounts $accounts) {}

    public function index(): Response
    {
        $people = $this->people->everyone();

        return Inertia::render('admin/StaffGroups', [
            'groups' => array_map(fn (SetupEntry $entry): array => self::entry($entry) + ['members' => $this->setup->members($entry->id), 'keepers' => $entry->keepers], $this->setup->entries(SetupKind::StaffGroup)),
            'types' => array_map(self::entry(...), $this->setup->entries(SetupKind::AbsenceType)),
            'people' => array_map(static fn (int $id, PersonName $name): array => ['id' => $id, 'name' => $name->display()], array_keys($people), array_values($people)),
            'accounts' => array_map(static fn (AccountSummary $account): array => [
                'id' => $account->id,
                'name' => ($people[$account->personId] ?? null)?->display() ?? $account->username,
                'username' => $account->username,
            ], $this->accounts->all()),
            'limits' => ['name' => AbsenceSetup::NAME_LENGTH],
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $name = $this->validate($request, ['name' => ['required', 'string']])['name'];
        $added = $this->setup->add(self::kind($kind), self::text($name), SignedIn::account($request));
        self::refuse($added instanceof SetupProblem ? $added : null);

        return $this->done('staff_groups.added');
    }

    public function update(Request $request, string $kind, int $entry): RedirectResponse
    {
        $name = $this->validate($request, ['name' => ['required', 'string']])['name'];
        self::refuse($this->found(fn (): ?SetupProblem => $this->setup->rename(self::kind($kind), $entry, self::text($name), SignedIn::account($request))));

        return $this->done('staff_groups.saved');
    }

    public function activate(Request $request, string $kind, int $entry): RedirectResponse
    {
        $active = (bool) $this->validate($request, ['active' => ['required', 'boolean']])['active'];
        $this->found(function () use ($request, $kind, $entry, $active): null {
            $this->setup->setActive(self::kind($kind), $entry, $active, SignedIn::account($request));

            return null;
        });

        return $this->done('staff_groups.saved');
    }

    public function move(Request $request, string $kind, int $entry): RedirectResponse
    {
        $step = $this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step'];
        $this->found(function () use ($request, $kind, $entry, $step): null {
            $this->setup->move(self::kind($kind), $entry, is_numeric($step) && (int) $step === -1 ? -1 : 1, SignedIn::account($request));

            return null;
        });

        return to_route('admin.staff-groups.index');
    }

    public function destroy(Request $request, string $kind, int $entry): RedirectResponse
    {
        self::refuse($this->found(fn (): ?SetupProblem => $this->setup->remove(self::kind($kind), $entry, SignedIn::account($request))));

        return $this->done('staff_groups.removed');
    }

    public function members(Request $request, int $group): RedirectResponse
    {
        $persons = self::ids($this->validate($request, ['persons' => ['present', 'array'], 'persons.*' => ['integer']])['persons'] ?? []);
        $this->found(function () use ($request, $group, $persons): null {
            $this->setup->setMembers($group, $persons, SignedIn::account($request));

            return null;
        });

        return $this->done('staff_groups.saved');
    }

    public function keepers(Request $request, int $group): RedirectResponse
    {
        $accounts = self::ids($this->validate($request, ['accounts' => ['present', 'array'], 'accounts.*' => ['integer']])['accounts'] ?? []);
        $this->found(function () use ($request, $group, $accounts): null {
            $this->setup->setKeepers($group, $accounts, SignedIn::account($request));

            return null;
        });

        return $this->done('staff_groups.saved');
    }

    /** @return array{id: int, name: string, active: bool, absences: int} */
    private static function entry(SetupEntry $entry): array
    {
        return ['id' => $entry->id, 'name' => self::shown($entry), 'active' => $entry->active, 'absences' => $entry->absences];
    }

    /** The name a reader sees: the entered name, or the shipped one in the reader's language. */
    public static function shown(SetupEntry $entry): string
    {
        $prefix = $entry->kind === SetupKind::StaffGroup ? 'staff_groups.shipped.' : 'absence_types.shipped.';
        $name = $entry->name ?? ($entry->shipped === null ? '' : __($prefix.$entry->shipped));

        return is_string($name) ? $name : '';
    }

    private static function kind(string $kind): SetupKind
    {
        return match ($kind) {
            'staff-groups' => SetupKind::StaffGroup,
            'absence-types' => SetupKind::AbsenceType,
            default => throw new NotFoundHttpException,
        };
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
     * Runs a change of an entry; one that does not exist, or a person or account that does not,
     * is not found.
     *
     * @param  callable(): ?SetupProblem  $change
     */
    private function found(callable $change): ?SetupProblem
    {
        try {
            return $change();
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
    }

    private static function refuse(?SetupProblem $problem): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages(['name' => __($problem->message())]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.staff-groups.index');
    }

    /** @return list<int> */
    private static function ids(mixed $values): array
    {
        return is_array($values) ? array_values(array_map(static fn (mixed $value): int => is_numeric($value) ? (int) $value : 0, $values)) : [];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
