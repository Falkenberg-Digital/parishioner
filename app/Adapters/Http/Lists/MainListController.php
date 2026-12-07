<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\SignedIn;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Scheduling\Contracts\Bookings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The booking list (FR-LST-022 criterion 2, ADR-0081): the result view of the reader's main list,
 * or of "everything current" for a reader who chose none, with the way to a new booking.
 */
final readonly class MainListController
{
    public function __construct(
        private ListReaders $readers,
        private SavedLists $lists,
        private ListMarks $marks,
        private ListNames $names,
        private ListDefinitions $definitions,
        private ListResults $results,
        private Bookings $bookings,
    ) {}

    public function index(Request $request): Response
    {
        // The address holds the view of the result and nothing else (ADR-0081 item 1).
        if (array_diff(array_map(strval(...), array_keys($request->query())), array_diff(ViewState::KEYS, ['cols'])) !== []) {
            throw new BadRequestHttpException;
        }
        $reader = $this->readers->of($request);
        $chosen = $this->marks->mainList($reader);
        $list = ($chosen === null ? null : $this->lists->find($reader, $chosen)) ?? $this->lists->fallback($reader);
        $state = ViewState::read($request->query(), false);
        $definition = $list->definition;
        $shown = $definition !== null && $this->definitions->problems($definition) === [];
        $columns = $this->marks->columns($reader, $list->id);

        return Inertia::render('bookings/Bookings', [
            // Which list the page shows, and whether the reader chose it.
            'list' => ['id' => $list->id, 'name' => $this->names->of($list), 'chosen' => $chosen === $list->id],
            'view' => $state->props(false),
            // A main list whose definition no longer holds shows nothing and says so on its own page.
            'result' => $shown ? $this->results->page(ListResults::inColumnsOf($definition, $columns), $reader, $state, $columns !== null) : null,
            'mayCreate' => $this->bookings->mayCreate(SignedIn::account($request)),
        ]);
    }
}
