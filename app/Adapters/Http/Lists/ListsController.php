<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\TranslatedNames;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\PrintChannelColumns;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\Lists\Contracts\SavedListProblem;
use App\Modules\Lists\Contracts\SavedListRefusal;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Lists\Contracts\TrafficLights;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Localisation\Regional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Saved lists for every signed-in account (FR-LST-019 to FR-LST-036, FR-LST-039, FR-LST-040,
 * FR-SRC-009, ADR-0079): the catalogue, a list with its result, the editor of its definition, and
 * what a user marks. The Lists module decides who sees and changes which list, and audits it.
 *
 * @phpstan-import-type Row from SearchState
 */
final readonly class ListsController
{
    public function __construct(
        private SavedLists $lists,
        private ListMarks $marks,
        private ListReaders $readers,
        private ListNames $names,
        private TranslatedNames $translations,
        private CriteriaForm $form,
        private ListDefinitions $definitions,
        private ListCounts $counts,
        private TrafficLightViews $lights,
        private ListResults $results,
        private ListPresentation $presentation,
        private Accounts $accounts,
        private People $people,
        private Regional $regional,
        private BookingCatalogs $catalogs,
        private CatalogNames $catalogNames,
        private PrintChannelColumns $channelColumns,
    ) {}

    public function index(Request $request): Response
    {
        $reader = $this->readers->of($request);
        $lists = $this->lists->visible($reader);
        $favourites = $this->marks->favourites($reader);
        $main = $this->marks->mainList($reader);
        $filed = [];
        $channelled = [];
        foreach ($lists as $list) {
            $count = $this->counts->of($list, $reader);
            $row = [
                'id' => $list->id,
                'name' => $this->names->of($list),
                'description' => $list->description,
                'kinds' => $list->definition === null ? [] : CriteriaForm::rows($list->definition)['kinds'],
                'count' => $count,
                // The reader's own traffic light on the list (FR-LST-071).
                'light' => $this->lights->of($reader, $list, $count),
                'changed' => $list->builtIn === null ? $list->changedAt->getTimestamp() : null,
                'owner' => $this->names->owner($list),
                'builtIn' => $list->builtIn !== null,
                'visibility' => $list->visibility->value,
                'hidden' => $list->hidden,
                'archived' => $list->archived,
                'changeable' => $list->changeable,
                'favourite' => in_array($list->id, $favourites, true),
                'main' => $list->id === $main,
            ];
            $filed[$this->names->groupOf($list)][] = $row;
            if ($list->printChannel !== null) {
                $channelled[$list->printChannel][] = $row;
            }
        }
        $groups = [];
        foreach ($this->names->groups() as $group) {
            // A group without a list the reader may see is not shown (FR-LST-025 criterion 3).
            if (isset($filed[$group['id']])) {
                $groups[] = ['id' => $group['id'], 'name' => $group['name'], 'lists' => $filed[$group['id']]];
            }
        }

        // Each active print channel with lists the reader may see has a section of its own (FR-PUB-054, ADR-0098 item 7).
        $channels = [];
        foreach ($this->catalogs->entries(CatalogKind::PrintChannel) as $channel) {
            if ($channel->active && isset($channelled[$channel->id])) {
                $channels[] = ['id' => $channel->id, 'name' => $this->catalogNames->of($channel), 'lists' => $channelled[$channel->id]];
            }
        }

        return Inertia::render('lists/Lists', [
            'groups' => $groups,
            'channels' => $channels,
            // Without a main list of their own, a user's views use "everything current" (FR-LST-022 criterion 3).
            'fallback' => $main === null ? $this->names->of($this->lists->fallback($reader)) : null,
            'lightDefaults' => TrafficLightViews::defaults(),
            'lightLimits' => self::lightLimits(),
            'administers' => $reader->administers,
        ]);
    }

    public function show(Request $request, int $list): Response|HttpResponse
    {
        $reader = $this->readers->of($request);
        $found = $this->lists->find($reader, $list);
        if ($found === null) {
            return $this->unavailable($request, $this->lights->kept($reader, $list) ? $list : null);
        }
        if (array_diff(array_map(strval(...), array_keys($request->query())), array_diff(ViewState::KEYS, ['cols'])) !== []) {
            throw new BadRequestHttpException;
        }
        // A saved list leaves out what has ended until its reader asks for it (ADR-0080 item 6).
        $state = ViewState::read($request->query(), false);
        $definition = $found->definition;
        // A stored definition that no longer holds is reported and returns nothing (FR-LST-010 criterion 3).
        $problems = $definition === null ? [new DefinitionProblem(null, DefinitionFault::NoKind)] : $this->definitions->problems($definition);
        $shown = $definition === null ? ['kinds' => [], 'rows' => []] : CriteriaForm::rows($definition);
        $columns = $this->marks->columns($reader, $found->id);
        // A list filed under a print channel shows the channel's columns, unless its reader chose their own (ADR-0098 item 7).
        $channelColumns = $columns === null && $found->printChannel !== null ? $this->channelColumns->of($found->printChannel) : null;

        return Inertia::render('lists/List', [
            ...$this->form->props($this->form->entries(array_column($shown['rows'], 'a'))),
            'list' => [
                ...$this->summary($found),
                'kinds' => $shown['kinds'],
                'rows' => $shown['rows'],
                'readable' => $definition !== null,
                'favourite' => in_array($found->id, $this->marks->favourites($reader), true),
                'main' => $this->marks->mainList($reader) === $found->id,
                'light' => $this->lights->of($reader, $found, $this->counts->of($found, $reader)),
            ],
            'lightDefaults' => TrafficLightViews::defaults(),
            'lightLimits' => self::lightLimits(),
            'problems' => $definition === null ? [] : $this->faults($problems, $definition),
            'view' => $state->props(false),
            'result' => $definition === null || $problems !== [] ? null : $this->results->page(ListResults::inColumnsOf($definition, $columns ?? $channelColumns), $reader, $state, $columns !== null),
            'administers' => $reader->administers,
        ]);
    }

    public function create(Request $request): Response
    {
        $reader = $this->readers->of($request);
        // "Save as list" hands the search of an address over (FR-SRC-009); the editor alone starts empty.
        $state = SearchState::read($request->query());
        // A search hands its columns and its order over with its rows.
        $view = ViewState::read($request->query(), true);
        $shown = new ListDefinition([], [], ListResults::columns($view->columns), $view->sort === [] ? null : array_map(static fn (array $sort): ListSort => new ListSort($sort['attribute'], $sort['descending']), $view->sort));
        // A new list starts with the columns the tenant offers.
        $offered = array_column($this->presentation->offered($this->form->entries()), 'name');
        $presented = ListPresentation::rows($shown);
        $presented['columns'] = array_values(array_filter($presented['columns'], static fn (array $column): bool => in_array($column['a'], $offered, true) || $view->columns !== []));
        $proposal = __($state->rows === [] ? 'lists.new.name' : 'lists.new.from_search');

        return $this->editor($reader, null, [
            'id' => null,
            'name' => $this->lists->freeName(is_string($proposal) ? $proposal : ''),
            'description' => '',
            'group' => null,
            'print_channel' => null,
            // A list saved from a search starts private (default of OQ-048), another one visible to all.
            'visibility' => ($state->rows === [] ? ListVisibility::AllUsers : ListVisibility::Private)->value,
            'owner' => $reader->account,
            'kinds' => $state->kinds,
            'rows' => $state->rows,
            ...$presented,
            'translations' => (object) [],
            'original' => '',
        ]);
    }

    public function edit(Request $request, int $list): Response|HttpResponse
    {
        $reader = $this->readers->of($request);
        $found = $this->lists->find($reader, $list);
        if ($found === null || $found->definition === null || ! $found->changeable) {
            return $this->unavailable($request);
        }

        return $this->editor($reader, $found, [
            'id' => $found->id,
            'name' => $this->names->of($found),
            'description' => $found->description ?? '',
            'group' => $found->group,
            'print_channel' => $found->printChannel,
            'visibility' => $found->visibility->value,
            'owner' => $found->owner,
            ...CriteriaForm::rows($found->definition),
            ...ListPresentation::rows($found->definition),
            'translations' => $this->translations->shown(ListNames::TYPE, [$found->id => $found->name])[$found->id],
            'original' => $found->name ?? '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $reader = $this->readers->of($request);
        $input = $this->input($request);
        $added = $this->lists->add($reader, new ListDetails($input['name'], $input['description'], $input['group'], $input['visibility'], $this->entered($request, null), $input['print_channel']));
        if ($added instanceof SavedListRefusal) {
            $this->refuse($added, $this->entered($request, null));

            return back();
        }
        // The optional names per language are saved right after the list exists (ADR-0066).
        $this->translations->save($request, ListNames::TYPE, $added, trim($input['name']), []);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('lists.saved')]);

        return to_route('lists.show', ['list' => $added]);
    }

    public function update(Request $request, int $list): RedirectResponse
    {
        $reader = $this->readers->of($request);
        $found = $this->lists->find($reader, $list) ?? throw new NotFoundHttpException;
        $input = $this->input($request);
        $definition = $this->entered($request, $found->definition);
        $before = $this->translations->stored(ListNames::TYPE, $list, $found->name);
        // The Name field holds the name as the editor reads it (ADR-0062).
        $name = $this->translations->entered($request, ListNames::TYPE, $list, $found->name, '', $input['name']) ?? ($found->name ?? $input['name']);
        $refusal = $this->lists->change($reader, $list, new ListDetails($name, $input['description'], $input['group'], $input['visibility'], $definition, $input['print_channel']));
        if ($refusal !== null) {
            $this->refuse($refusal, $definition);
        }
        $this->translations->save($request, ListNames::TYPE, $list, $this->lists->find($reader, $list)?->name, $before);
        if ($reader->administers && $input['owner'] !== null && $input['owner'] !== $found->owner) {
            $this->refuse(self::refusal($this->lists->transfer($reader, $list, $input['owner'])), $definition);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('lists.saved')]);

        // Who made a list of theirs private for somebody else no longer sees it.
        return $this->lists->find($reader, $list) === null ? to_route('lists.index') : to_route('lists.show', ['list' => $list]);
    }

    public function destroy(Request $request, int $list): RedirectResponse
    {
        $problem = $this->lists->delete($this->readers->of($request), $list);
        if ($problem === SavedListProblem::NotAvailable) {
            throw new NotFoundHttpException;
        }
        Inertia::flash('toast', $problem === null ? ['type' => 'success', 'message' => __('lists.deleted')] : ['type' => 'error', 'message' => __($problem->message())]);

        return to_route('lists.index');
    }

    public function duplicate(Request $request, int $list): RedirectResponse
    {
        $reader = $this->readers->of($request);
        $source = $this->lists->find($reader, $list) ?? throw new NotFoundHttpException;
        $name = __('lists.copy_of', ['name' => $this->names->of($source)]);
        $copy = $this->lists->duplicate($reader, $list, is_string($name) ? $name : '');
        if ($copy instanceof SavedListRefusal) {
            throw new NotFoundHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('lists.duplicated')]);

        return to_route('lists.edit', ['list' => $copy]);
    }

    /** The favourite and the main list of the signed-in account (FR-LST-021, FR-LST-022, FR-LST-036). */
    public function mark(Request $request, int $list): RedirectResponse
    {
        $reader = $this->readers->of($request);
        $input = Validator::make($request->all(), ['favourite' => ['sometimes', 'boolean'], 'main' => ['sometimes', 'boolean']])->validate();
        $done = true;
        if (array_key_exists('favourite', $input)) {
            $done = $this->marks->setFavourite($reader, $list, (bool) $input['favourite']);
        }
        if ($done && array_key_exists('main', $input)) {
            $done = (bool) $input['main'] ? $this->marks->setMainList($reader, $list) : ($this->marks->mainList($reader) !== $list || $this->marks->setMainList($reader, null));
        }
        if (! $done) {
            throw new NotFoundHttpException;
        }

        return back();
    }

    /** The columns the signed-in account shows a list in, instead of the list's own; without columns the choice is taken back (FR-LST-063). */
    public function columns(Request $request, int $list): RedirectResponse
    {
        $reader = $this->readers->of($request);
        if ($this->lists->find($reader, $list) === null) {
            throw new NotFoundHttpException;
        }
        $columns = $request->input('columns');
        if ($columns !== null && ! is_array($columns)) {
            throw new BadRequestHttpException;
        }
        /** @var ?list<string> $columns the Lists module checks what the array holds */
        if (! $this->marks->setColumns($reader, $list, $columns)) {
            throw ValidationException::withMessages(['columns' => __('lists.columns.invalid')]);
        }

        return back();
    }

    /** Archiving a list, and hiding a built-in one from users who are not administrators (ADR-0079 items 5 and 8). */
    public function state(Request $request, int $list): RedirectResponse
    {
        $reader = $this->readers->of($request);
        $input = Validator::make($request->all(), ['archived' => ['sometimes', 'boolean'], 'hidden' => ['sometimes', 'boolean']])->validate();
        $problem = null;
        if (array_key_exists('archived', $input)) {
            $problem = $this->lists->setArchived($reader, $list, (bool) $input['archived']);
        }
        if ($problem === null && array_key_exists('hidden', $input)) {
            $problem = $this->lists->setHidden($reader, $list, (bool) $input['hidden']);
        }
        if ($problem === SavedListProblem::NotAvailable) {
            throw new NotFoundHttpException;
        }
        if ($problem !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __($problem->message())]);
        }

        return back();
    }

    /**
     * One action on several lists of the catalogue (FR-LST-034): each list the user may not act on
     * is skipped and named with its reason.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $reader = $this->readers->of($request);
        $input = Validator::make($request->all(), [
            'action' => ['required', Rule::in(['favourite', 'unfavourite', 'delete'])],
            'lists' => ['required', 'array', 'min:1', 'max:200'],
            'lists.*' => ['integer'],
        ])->validate();
        $done = 0;
        $skipped = [];
        foreach (is_array($input['lists']) ? $input['lists'] : [] as $id) {
            $id = is_numeric($id) ? (int) $id : 0;
            $list = $this->lists->find($reader, $id);
            $problem = match (true) {
                $list === null => SavedListProblem::NotAvailable,
                $input['action'] === 'delete' => $this->lists->delete($reader, $id),
                default => $this->marks->setFavourite($reader, $id, $input['action'] === 'favourite') ? null : SavedListProblem::NotAvailable,
            };
            if ($problem === null) {
                $done++;
            } else {
                $reason = __('lists.skipped.'.$problem->value);
                $skipped[] = ($list === null ? '#'.$id : $this->names->of($list)).' ('.(is_string($reason) ? $reason : $problem->value).')';
            }
        }
        $message = trans_choice('lists.bulk.'.(is_string($input['action']) ? $input['action'] : ''), $done, ['count' => $done]);
        if ($skipped !== []) {
            $message .= ' '.__('lists.bulk.skipped', ['lists' => implode(', ', $skipped)]);
        }
        Inertia::flash('toast', ['type' => $skipped === [] ? 'success' : 'warning', 'message' => $message]);

        return to_route('lists.index');
    }

    private function channelName(int $channel): string
    {
        foreach ($this->catalogs->entries(CatalogKind::PrintChannel) as $entry) {
            if ($entry->id === $channel) {
                return $this->catalogNames->of($entry);
            }
        }

        return '';
    }

    /** @return array<string, mixed> what every page shows of a list */
    private function summary(SavedList $list): array
    {
        $groups = array_column($this->names->groups(), 'name', 'id');

        return [
            'id' => $list->id,
            'name' => $this->names->of($list),
            'description' => $list->description,
            'group' => $groups[$this->names->groupOf($list)] ?? '',
            'printChannel' => $list->printChannel === null ? null : $this->channelName($list->printChannel),
            'visibility' => $list->visibility->value,
            'owner' => $this->names->owner($list),
            'changed' => $list->builtIn === null ? $list->changedAt->getTimestamp() : null,
            'builtIn' => $list->builtIn !== null,
            'hidden' => $list->hidden,
            'archived' => $list->archived,
            'changeable' => $list->changeable,
        ];
    }

    /**
     * The editor of a list (ADR-0079 item 10).
     *
     * @param  array<string, mixed>  $list
     */
    private function editor(ListReader $reader, ?SavedList $stored, array $list): Response
    {
        $rows = is_array($list['rows'] ?? null) ? $list['rows'] : [];
        $owns = $stored === null || $stored->owner === $reader->account;
        $accounts = [];
        foreach ($reader->administers && $stored !== null ? $this->accounts->all() : [] as $account) {
            $accounts[] = ['id' => $account->id, 'name' => $this->people->displayName($account->personId) ?? $account->username];
        }

        return Inertia::render('lists/ListForm', [
            ...$this->form->props($this->form->entries(array_values(array_filter(array_column($rows, 'a'), is_string(...))))),
            'columns' => $this->presentation->offered($this->form->entries()),
            'colours' => $this->presentation->colours($this->form->entries()),
            'list' => $list,
            // A deactivated group takes no new list; the one a list is filed under stays on offer.
            'groups' => array_values(array_filter($this->names->groups(), static fn (array $group): bool => ! $group['other'] && ($group['active'] || $group['id'] === $stored?->group))),
            // A deactivated print channel takes no new list either (ADR-0098 item 1).
            'printChannels' => array_values(array_map(
                fn (CatalogEntry $channel): array => ['id' => $channel->id, 'name' => $this->catalogNames->of($channel)],
                array_filter($this->catalogs->entries(CatalogKind::PrintChannel), static fn (CatalogEntry $channel): bool => $channel->active || $channel->id === $stored?->printChannel),
            )),
            'visibilities' => array_values(array_filter([
                ListVisibility::AllUsers->value,
                $owns ? ListVisibility::Private->value : null,
                $reader->administers ? ListVisibility::AdministratorsOnly->value : null,
            ])),
            'accounts' => $accounts,
            'limits' => ['name' => SavedLists::NAME_LENGTH, 'description' => SavedLists::DESCRIPTION_LENGTH, 'columns' => ListColumn::MAX, 'label' => ListColumn::LABEL_LENGTH, 'sorts' => ListSort::MAX],
            'locales' => $this->regional->current()->enabled,
        ]);
    }

    /** @return array{name: string, description: ?string, group: ?int, visibility: ListVisibility, owner: ?int, print_channel: ?int} */
    private function input(Request $request): array
    {
        $input = Validator::make($request->all(), [
            'name' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'group' => ['nullable', 'integer'],
            'visibility' => ['required', Rule::enum(ListVisibility::class)],
            'owner' => ['nullable', 'integer'],
            'print_channel' => ['nullable', 'integer'],
        ])->validate();

        return [
            'name' => is_string($input['name']) ? $input['name'] : '',
            'description' => is_string($input['description'] ?? null) ? $input['description'] : null,
            'group' => is_numeric($input['group'] ?? null) ? (int) $input['group'] : null,
            'visibility' => ListVisibility::from(is_string($input['visibility']) ? $input['visibility'] : ''),
            'owner' => is_numeric($input['owner'] ?? null) ? (int) $input['owner'] : null,
            'print_channel' => is_numeric($input['print_channel'] ?? null) ? (int) $input['print_channel'] : null,
        ];
    }

    /**
     * The definition the form sent, with all four linkages; a row that cannot be read is refused
     * on its position.
     *
     * @param  ?ListDefinition  $stored  the stored definition, whose attributes stay known, and whose colour rule is kept by a form that names none
     */
    private function entered(Request $request, ?ListDefinition $stored): ListDefinition
    {
        $used = $stored === null ? [] : array_column(CriteriaForm::rows($stored)['rows'], 'a');
        [$kinds, $rows] = SearchState::parts($request->input('kinds', []), $request->input('rows'));
        [$definition, $problems] = CriteriaForm::definition($kinds, $rows, $this->form->entries($used), Linkage::cases());
        if ($definition === null) {
            $this->refuse(new SavedListRefusal(SavedListProblem::Definition, $problems), new ListDefinition([], []));
        }
        [$columns, $sort] = ListPresentation::entered($request);

        $colour = $request->input('colour');

        return new ListDefinition($definition->kinds ?? [], $definition->criteria ?? [], $columns, $sort, is_string($colour) ? $colour : $stored->colour ?? ListDefinition::DEFAULT_COLOUR);
    }

    /** Turns a refusal into validation errors on the fields and rows it concerns. */
    private function refuse(?SavedListRefusal $refusal, ListDefinition $definition): void
    {
        if ($refusal === null) {
            return;
        }
        if ($refusal->problem === SavedListProblem::NotAvailable) {
            throw new NotFoundHttpException;
        }
        $field = match ($refusal->problem) {
            SavedListProblem::InvalidDescription => 'description',
            SavedListProblem::UnknownGroup => 'group',
            SavedListProblem::UnknownPrintChannel => 'print_channel',
            SavedListProblem::NotAllowed => 'visibility',
            SavedListProblem::Definition => 'definition',
            default => 'name',
        };
        $messages = [$field => __($refusal->problem->message())];
        foreach ($this->faults($refusal->rows, $definition) as $fault) {
            $messages[$fault['row'] === null ? (ListPresentation::field(DefinitionFault::from($fault['fault'])) ?? 'kinds') : 'rows.'.$fault['row']] = $fault['message'];
        }

        throw ValidationException::withMessages($messages);
    }

    private static function refusal(?SavedListProblem $problem): ?SavedListRefusal
    {
        return $problem === null ? null : new SavedListRefusal($problem);
    }

    /**
     * The problems of a definition in words; a row that does not apply names the booking kinds it
     * does not apply to (FR-LST-010 criterion 1).
     *
     * @param  list<DefinitionProblem>  $problems
     * @return list<array{row: ?int, fault: string, message: string}>
     */
    private function faults(array $problems, ListDefinition $definition): array
    {
        $entries = $this->form->entries(array_map(static fn (ListCriterion $criterion): string => $criterion->attribute, $definition->criteria));

        return array_map(function (DefinitionProblem $problem) use ($definition, $entries): array {
            $message = __('search.fault.'.$problem->fault->value);
            $criterion = $problem->row === null ? null : ($definition->criteria[$problem->row] ?? null);
            if ($problem->fault === DefinitionFault::NotApplicable && $criterion !== null && isset($entries[$criterion->attribute])) {
                $missing = array_udiff($definition->kinds, $entries[$criterion->attribute]->kinds, static fn (BookingKind $one, BookingKind $other): int => $one->value <=> $other->value);
                $message = __('lists.fault.not_applicable', ['kinds' => implode(', ', array_map(static fn (BookingKind $kind): string => (string) __('bookings.kind.'.$kind->value), $missing))]);
            }

            return ['row' => $problem->row, 'fault' => $problem->fault->value, 'message' => is_string($message) ? $message : $problem->fault->value];
        }, $problems);
    }

    /**
     * A list that does not exist, or not for this reader, says so and gives nothing away (FR-LST-020 criterion 3).
     *
     * @param  ?int  $light  the list the reader still has a traffic light on, which the page offers to remove (ADR-0083 item 10)
     */
    private function unavailable(Request $request, ?int $light = null): HttpResponse
    {
        return Inertia::render('lists/Unavailable', ['light' => $light])->toResponse($request)->setStatusCode(404);
    }

    /** @return array{conditions: int, label: int, boundary: int} */
    private static function lightLimits(): array
    {
        return ['conditions' => TrafficLights::MAX_CONDITIONS, 'label' => TrafficLights::LABEL_LENGTH, 'boundary' => TrafficLights::MAX_BOUNDARY];
    }
}
