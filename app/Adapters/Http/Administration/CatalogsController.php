<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\SignedIn;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Modules\Scheduling\Contracts\ServiceCarries;
use App\Platform\Localisation\ContentTranslations;
use App\Platform\Localisation\Regional;
use App\Platform\Localisation\Translation;
use App\Platform\Localisation\TranslationSource;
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
    public function __construct(
        private BookingCatalogs $catalogs,
        private ContentTranslations $translations,
        private CatalogNames $names,
        private Regional $regional,
    ) {}

    public function index(): Response
    {
        return Inertia::render('admin/Catalogs', [
            'roles' => $this->entries(CatalogKind::Role),
            'services' => $this->entries(CatalogKind::Service),
            'blockReasons' => $this->entries(CatalogKind::BlockReason),
            'rentalStatuses' => $this->entries(CatalogKind::RentalStatus),
            'carries' => array_map(static fn (ServiceCarries $carries): string => $carries->value, ServiceCarries::cases()),
            'limits' => ['name' => BookingCatalogs::NAME_LENGTH],
            'locales' => $this->regional->current()->enabled,
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        $added = $this->catalogs->addRole(self::text($input['name']));
        self::refuse($added instanceof CatalogProblem ? $added : null);
        if (is_int($added)) {
            $this->translate($request, CatalogKind::Role, $added, []);
        }

        return $this->done('catalogs.added');
    }

    public function storeService(Request $request): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string'], 'carries' => self::carriesRule()]);
        $added = $this->catalogs->addService(self::text($input['name']), ServiceCarries::from(self::text($input['carries'])));
        self::refuse($added instanceof CatalogProblem ? $added : null);
        if (is_int($added)) {
            $this->translate($request, CatalogKind::Service, $added, []);
        }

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
        if (is_int($added)) {
            $this->translate($request, $kind, $added, []);
        }

        return $this->done('catalogs.added');
    }

    private function renameEntry(Request $request, CatalogKind $kind, int $entry): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        $before = $this->stored($kind, $entry);
        self::refuse($this->found(fn (): ?CatalogProblem => $this->rename($request, $kind, $entry, self::text($input['name']))));
        $this->translate($request, $kind, $entry, $before);

        return $this->done('catalogs.saved');
    }

    public function updateRole(Request $request, int $role): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string']]);
        $before = $this->stored(CatalogKind::Role, $role);
        self::refuse($this->found(fn (): ?CatalogProblem => $this->rename($request, CatalogKind::Role, $role, self::text($input['name']))));
        $this->translate($request, CatalogKind::Role, $role, $before);

        return $this->done('catalogs.saved');
    }

    public function updateService(Request $request, int $service): RedirectResponse
    {
        $input = $this->validate($request, ['name' => ['required', 'string'], 'carries' => self::carriesRule()]);
        $before = $this->stored(CatalogKind::Service, $service);
        self::refuse($this->found(function () use ($request, $service, $input): ?CatalogProblem {
            $problem = $this->rename($request, CatalogKind::Service, $service, self::text($input['name']));
            if ($problem === null) {
                $this->catalogs->setCarries($service, ServiceCarries::from(self::text($input['carries'])));
            }

            return $problem;
        }));
        $this->translate($request, CatalogKind::Service, $service, $before);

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

    /** @return list<array<string, mixed>> */
    private function entries(CatalogKind $kind): array
    {
        $entries = $this->catalogs->entries($kind);
        $originals = [];
        foreach ($entries as $entry) {
            $originals[$entry->id] = $entry->name;
        }
        $translations = $this->translations->of(CatalogNames::type($kind), CatalogNames::FIELD, $originals);

        return array_map(fn (CatalogEntry $entry): array => [
            'id' => $entry->id,
            'name' => $this->names->of($entry),
            'original' => CatalogNames::original($entry),
            'translations' => (object) array_map(static fn (Translation $translation): array => [
                'text' => $translation->text,
                'current' => $translation->current,
                'source' => $translation->source->value,
            ], $translations[$entry->id] ?? []),
            'default' => $entry->name === null,
            'active' => $entry->active,
            'carries' => $entry->carries?->value,
        ], $entries);
    }

    /**
     * Saves the translations the form sent that differ from the stored ones (ADR-0060 item 6); none
     * is required, and an empty one removes it.
     *
     * @param  array<string, Translation>  $before  the stored translations the form was filled from
     */
    private function translate(Request $request, CatalogKind $kind, int $id, array $before): void
    {
        $input = $this->validate($request, ['translations' => ['sometimes', 'array'], 'translations.*' => ['nullable', 'string']]);
        $sent = is_array($input['translations'] ?? null) ? $input['translations'] : [];
        $entry = null;
        foreach ($this->catalogs->entries($kind) as $candidate) {
            $entry = $candidate->id === $id ? $candidate : $entry;
        }
        if ($sent === [] || $entry === null) {
            return;
        }
        // What the form was filled from: a field left as it was does not undo the Name field's edit.
        $stored = $before;
        $problems = [];
        foreach ($sent as $locale => $text) {
            $text = trim(self::text($text));
            if (! is_string($locale) || $text === ($stored[$locale]->text ?? '')) {
                continue;
            }
            $problem = $this->translations->save(CatalogNames::type($kind), $id, CatalogNames::FIELD, $locale, $text, $entry->name, TranslationSource::Person, SignedIn::account($request));
            if ($problem !== null) {
                $problems["translations.{$locale}"] = __($problem->message());
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * What the form was filled from: the translations stored for the entry, by language.
     *
     * @return array<string, Translation>
     */
    private function stored(CatalogKind $kind, int $id): array
    {
        foreach ($this->catalogs->entries($kind) as $entry) {
            if ($entry->id === $id) {
                return $this->translations->of(CatalogNames::type($kind), CatalogNames::FIELD, [$id => $entry->name])[$id] ?? [];
            }
        }

        return [];
    }

    /**
     * The Name field holds the name as the editor reads it. Sent back as shown, it changes nothing
     * (that keeps a default in each reader's language, ADR-0049 item 2). Changed, it is the editor's
     * language: a translation into it when the shown name is one (of any language), otherwise the entered name itself (ADR-0060, ADR-0062).
     */
    private function rename(Request $request, CatalogKind $kind, int $id, string $name): ?CatalogProblem
    {
        foreach ($this->catalogs->entries($kind) as $entry) {
            if ($entry->id !== $id) {
                continue;
            }
            $shown = $this->names->resolve($entry);
            if (trim($name) === $shown['text']) {
                return null;
            }
            $locale = app()->getLocale();
            if ($shown['locale'] !== null) {
                $problem = $this->translations->save(CatalogNames::type($kind), $id, CatalogNames::FIELD, $locale, trim($name), $entry->name, TranslationSource::Person, SignedIn::account($request));
                if ($problem !== null) {
                    throw ValidationException::withMessages(['name' => __($problem->message())]);
                }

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
