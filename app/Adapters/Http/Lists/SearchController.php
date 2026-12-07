<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The criteria search, the advanced search behind the quick one (FR-SRC-004 to FR-SRC-008,
 * FR-SRC-015 to FR-SRC-022, ADR-0078, ADR-0082 item 2): one page whose address is the search. The rows of the address become a list definition, which is checked against
 * what the tenant offers and run through the one evaluation; nothing is stored.
 */
final readonly class SearchController
{
    public function __construct(
        private CriteriaForm $form,
        private ListDefinitions $definitions,
        private ListResults $results,
        private ListReaders $readers,
    ) {}

    public function index(Request $request): Response
    {
        $state = SearchState::read($request->query());
        // The address of a search is the whole question, so past bookings are part of it (ADR-0080 item 6).
        $view = ViewState::read($request->query(), true);
        $entries = $this->form->entries();
        // An ad-hoc search links its rows by "and" and "or" only (ADR-0078 item 3).
        [$definition, $problems] = CriteriaForm::definition($state->kinds, $state->rows, $entries, [Linkage::And, Linkage::Or]);
        if ($definition !== null) {
            $definition = new ListDefinition($definition->kinds, $definition->criteria, ListResults::columns($view->columns));
            $problems = $this->definitions->problemsOfSearching($definition);
        }

        return Inertia::render('search/Search', [
            ...$this->form->props($entries),
            'search' => ['kinds' => $state->kinds, 'rows' => $state->rows],
            'view' => $view->props(true),
            'problems' => array_map(static fn (DefinitionProblem $problem): array => ['row' => $problem->row, 'fault' => $problem->fault->value], $problems),
            // Without a row a search returns nothing and says so (FR-SRC-004 criterion 4).
            'result' => $definition === null || $problems !== [] || $state->rows === [] ? null : $this->results->page($definition, $this->readers->of($request), $view, $view->columns !== []),
        ]);
    }
}
