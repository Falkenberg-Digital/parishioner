<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Modules\Scheduling\Contracts\ServiceCarries;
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
 * The tenant's role, service, block reason and rental status catalogs for holders of administer
 * tenant (FR-ADM-021, FR-BKG-026, FR-BKG-029, ADR-0049, ADR-0057): add, rename, reorder, deactivate
 * and reactivate; a service also says what it carries. Every
 * change is audited by the Scheduling module.
 */
final readonly class CatalogsController
{
    public function __construct(private BookingCatalogs $catalogs) {}

    public function index(): Response
    {
        return Inertia::render('admin/Catalogs', [
            'roles' => array_map(self::entry(...), $this->catalogs->entries(CatalogKind::Role)),
            'services' => array_map(self::entry(...), $this->catalogs->entries(CatalogKind::Service)),
            'blockReasons' => array_map(self::entry(...), $this->catalogs->entries(CatalogKind::BlockReason)),
            'rentalStatuses' => array_map(self::entry(...), $this->catalogs->entries(CatalogKind::RentalStatus)),
            'carries' => array_map(static fn (ServiceCarries $carries): string => $carries->value, ServiceCarries::cases()),
            'limits' => ['name' => BookingCatalogs::NAME_LENGTH],
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        $added = $this->catalogs->addRole(self::text($input['name']));
        self::refuse($added instanceof CatalogProblem ? $added : null);

        return $this->done('catalogs.added');
    }

    public function storeService(Request $request): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string'], 'carries' => self::carriesRule()]);
        $added = $this->catalogs->addService(self::text($input['name']), ServiceCarries::from(self::text($input['carries'])));
        self::refuse($added instanceof CatalogProblem ? $added : null);

        return $this->done('catalogs.added');
    }

    public function storeBlockReason(Request $request): RedirectResponse
    {
        return $this->addEntry($request, CatalogKind::BlockReason);
    }

    public function updateBlockReason(Request $request, int $blockReason): RedirectResponse
    {
        return $this->renameEntry($request, CatalogKind::BlockReason, $blockReason);
    }

    public function activateBlockReason(Request $request, int $blockReason): RedirectResponse
    {
        return $this->activate($request, CatalogKind::BlockReason, $blockReason);
    }

    public function moveBlockReason(Request $request, int $blockReason): RedirectResponse
    {
        return $this->move($request, CatalogKind::BlockReason, $blockReason);
    }

    public function storeRentalStatus(Request $request): RedirectResponse
    {
        return $this->addEntry($request, CatalogKind::RentalStatus);
    }

    public function updateRentalStatus(Request $request, int $rentalStatus): RedirectResponse
    {
        return $this->renameEntry($request, CatalogKind::RentalStatus, $rentalStatus);
    }

    public function activateRentalStatus(Request $request, int $rentalStatus): RedirectResponse
    {
        return $this->activate($request, CatalogKind::RentalStatus, $rentalStatus);
    }

    public function moveRentalStatus(Request $request, int $rentalStatus): RedirectResponse
    {
        return $this->move($request, CatalogKind::RentalStatus, $rentalStatus);
    }

    /** Adds a block reason or a rental status (ADR-0057 items 3 and 4). */
    private function addEntry(Request $request, CatalogKind $kind): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        $added = $this->catalogs->addEntry($kind, self::text($input['name']));
        self::refuse($added instanceof CatalogProblem ? $added : null);

        return $this->done('catalogs.added');
    }

    private function renameEntry(Request $request, CatalogKind $kind, int $entry): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        self::refuse($this->found(fn (): ?CatalogProblem => $this->rename($kind, $entry, self::text($input['name']))));

        return $this->done('catalogs.saved');
    }

    public function updateRole(Request $request, int $role): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        self::refuse($this->found(fn (): ?CatalogProblem => $this->rename(CatalogKind::Role, $role, self::text($input['name']))));

        return $this->done('catalogs.saved');
    }

    public function updateService(Request $request, int $service): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string'], 'carries' => self::carriesRule()]);
        self::refuse($this->found(function () use ($service, $input): ?CatalogProblem {
            $problem = $this->rename(CatalogKind::Service, $service, self::text($input['name']));
            if ($problem === null) {
                $this->catalogs->setCarries($service, ServiceCarries::from(self::text($input['carries'])));
            }

            return $problem;
        }));

        return $this->done('catalogs.saved');
    }

    public function activateRole(Request $request, int $role): RedirectResponse
    {
        return $this->activate($request, CatalogKind::Role, $role);
    }

    public function activateService(Request $request, int $service): RedirectResponse
    {
        return $this->activate($request, CatalogKind::Service, $service);
    }

    public function moveRole(Request $request, int $role): RedirectResponse
    {
        return $this->move($request, CatalogKind::Role, $role);
    }

    public function moveService(Request $request, int $service): RedirectResponse
    {
        return $this->move($request, CatalogKind::Service, $service);
    }

    /** @return array<string, mixed> */
    private static function entry(CatalogEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'name' => $entry->name ?? __($entry->defaultLabel() ?? ''),
            'default' => $entry->name === null,
            'active' => $entry->active,
            'carries' => $entry->carries?->value,
        ];
    }

    /**
     * Renames an entry, unless it is a default that was sent back with the name it shows: that keeps
     * it in each reader's language (ADR-0049 item 2).
     */
    private function rename(CatalogKind $kind, int $id, string $name): ?CatalogProblem
    {
        foreach ($this->catalogs->entries($kind) as $entry) {
            $label = $entry->defaultLabel();
            if ($entry->id === $id && $label !== null && trim($name) === __($label)) {
                return null;
            }
        }

        return $this->catalogs->rename($kind, $id, $name);
    }

    private function activate(Request $request, CatalogKind $kind, int $id): RedirectResponse
    {
        $active = $this->validate($request, ['active' => ['required', 'boolean']])['active'];
        self::refuse($this->found(fn (): ?CatalogProblem => $this->catalogs->setActive($kind, $id, (bool) $active)));

        return $this->done('catalogs.saved');
    }

    private function move(Request $request, CatalogKind $kind, int $id): RedirectResponse
    {
        $step = $this->validate($request, ['step' => ['required', 'integer', 'in:-1,1']])['step'];
        $this->found(function () use ($kind, $id, $step): null {
            $this->catalogs->move($kind, $id, is_numeric($step) && (int) $step === -1 ? -1 : 1);

            return null;
        });

        return to_route('admin.catalogs.index');
    }

    /** @return list<mixed> */
    private static function carriesRule(): array
    {
        return ['required', 'string', Rule::enum(ServiceCarries::class)];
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
     * Runs a change of an entry; one that does not exist is not found.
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

    /** Turns a refusal into a validation error on the name, or on the state (NFR-SEC-026 criterion 3). */
    private static function refuse(?CatalogProblem $problem): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem === CatalogProblem::Needed ? 'active' : 'name' => __($problem->message())]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.catalogs.index');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
