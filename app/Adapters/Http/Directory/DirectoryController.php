<?php

declare(strict_types=1);

namespace App\Adapters\Http\Directory;

use App\Adapters\Http\Lists\ViewState;
use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\ContactDetails;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\DirectoryQuery;
use App\Modules\People\Contracts\DirectorySort;
use App\Modules\People\Contracts\DirectoryView;
use App\Modules\People\Contracts\DuplicateCandidate;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonDetails;
use App\Modules\People\Contracts\PersonDraft;
use App\Modules\People\Contracts\PersonGroup;
use App\Modules\People\Contracts\PersonGroups;
use App\Modules\People\Contracts\PersonRefusal;
use App\Modules\People\Contracts\Visibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The directory (ADR-0092): the alphabetical, grouped and archive views with one column set, the
 * person card, and the form of an account with the directory permission. Every view is in its
 * address, but a typed name or function is not: it is kept in the session under an opaque key, so
 * that an address never carries personal data (FR-DIR-034).
 */
final readonly class DirectoryController
{
    /** The parameters a view reads from its address. */
    private const array KEYS = ['view', 'sort', 'desc', 'group', 'page', 'size', 'open', 'n'];

    public function __construct(
        private Directory $directory,
        private PersonGroups $groups,
        private People $people,
        private Accounts $accounts,
        private Permissions $permissions,
        private GroupNames $names,
    ) {}

    public function index(Request $request): Response
    {
        $account = SignedIn::account($request);
        $view = DirectoryView::tryFrom(self::text($request->query('view'))) ?? DirectoryView::Alphabetical;
        $sort = DirectorySort::tryFrom(self::text($request->query('sort'))) ?? DirectorySort::FamilyName;
        $size = (int) self::text($request->query('size'));
        $size = in_array($size, ViewState::SIZES, true) ? $size : ViewState::DEFAULT_SIZE;
        $narrowing = $this->narrowing($request);
        $groups = $this->groups->all();
        $known = array_map(static fn (PersonGroup $group): int => $group->id, $groups);
        $group = (int) self::text($request->query('group'));
        $group = in_array($group, $known, true) ? $group : null;
        $open = array_values(array_intersect(self::ids($request->query('open')), $known));
        $query = new DirectoryQuery($view, $sort, $request->query('desc') === '1', $narrowing['name'], $narrowing['function'], $group, max(1, (int) self::text($request->query('page'))), $size);
        $page = $view === DirectoryView::Grouped ? null : $this->directory->page($query, $account);
        $contact = in_array(Permission::ViewContactData, $this->permissions->held($account), true);
        $groupNames = $this->names->of($groups);

        return Inertia::render('directory/Directory', [
            'view' => $view->value,
            'sort' => $sort->value,
            'descending' => $query->descending,
            'group' => $group,
            'size' => $size,
            'sizes' => ViewState::SIZES,
            'open' => $open,
            'narrowing' => $narrowing['key'] === null ? null : ['key' => $narrowing['key'], 'name' => $narrowing['name'], 'function' => $narrowing['function']],
            // One column set for every view; contact columns only for who may read contact data (FR-DIR-017).
            'columns' => [...['number', 'name', 'abbreviation', 'function', 'groups', 'visibility'], ...($contact ? ['phones', 'emails'] : [])],
            'people' => $page === null ? null : [
                'rows' => array_map(fn (PersonDetails $person): array => $this->row($person, $groupNames), $page->people),
                'total' => $page->total,
                'page' => $page->page,
                'lastPage' => $page->lastPage(),
            ],
            'groups' => array_map(fn (PersonGroup $entry): array => [
                'id' => $entry->id,
                'name' => $groupNames[$entry->id],
                'parent' => $entry->parent,
                'parish' => $entry->parish,
                'active' => $entry->active,
                'members' => $entry->members,
                'children' => $entry->children,
                'people' => $view === DirectoryView::Grouped && in_array($entry->id, $open, true)
                    ? array_map(fn (PersonDetails $person): array => $this->row($person, $groupNames), $this->directory->page(new DirectoryQuery(DirectoryView::Grouped, $sort, $query->descending, $query->name, $query->function, $entry->id, 1, Directory::MAX_PAGE_SIZE), $account)->people)
                    : null,
                'addresses' => $view === DirectoryView::Grouped ? $this->directory->groupAddresses($entry->id, $account) : [],
            ], $groups),
            'parishes' => $this->names->parishes(),
            'mayMaintain' => $this->directory->mayMaintain($account),
        ]);
    }

    /**
     * Keeps a typed name or function in the session and leads to the view with its key (FR-DIR-019,
     * FR-DIR-034); an empty narrowing clears it.
     */
    public function narrow(Request $request): RedirectResponse
    {
        $name = self::typed($request->input('name'));
        $function = self::typed($request->input('function'));
        $kept = [];
        foreach (self::KEYS as $key) {
            $value = $request->input('keep.'.$key);
            if (is_string($value) && $value !== '' && $key !== 'n' && $key !== 'page') {
                $kept[$key] = $value;
            }
        }
        if ($name !== '' || $function !== '') {
            $key = bin2hex(random_bytes(6));
            $request->session()->put('directory.narrowing.'.$key, ['name' => mb_substr($name, 0, 100), 'function' => mb_substr($function, 0, 100)]);
            $kept['n'] = $key;
        }

        return redirect()->route('people.index', $kept);
    }

    public function show(Request $request, int $person): Response
    {
        $account = SignedIn::account($request);
        $details = $this->directory->details($person, $account) ?? throw new NotFoundHttpException;
        $groupNames = $this->names->of($this->groups->all());

        return Inertia::render('directory/Person', [
            'person' => [
                ...$this->row($details, $groupNames),
                'profession' => $details->profession,
                'history' => $details->history === null ? null : [
                    'createdBy' => $this->accountName($details->history->createdBy),
                    'createdAt' => $details->history->createdAt->getTimestamp(),
                    'changedBy' => $this->accountName($details->history->changedBy),
                    'changedAt' => $details->history->changedAt->getTimestamp(),
                ],
            ],
            'mayMaintain' => $this->directory->mayMaintain($account),
            'back' => self::wayBack($request->query('from')),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, null);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = SignedIn::account($request);
        $draft = $this->draft($request);
        $candidates = $this->directory->duplicates($draft);
        $created = $this->directory->create($draft, $account);
        if ($created instanceof PersonRefusal) {
            self::refuse($created);
        }
        $this->warn($candidates);

        return to_route('people.show', $created);
    }

    public function edit(Request $request, int $person): Response
    {
        $details = $this->directory->details($person, SignedIn::account($request)) ?? throw new NotFoundHttpException;

        return $this->form($details, $person);
    }

    public function update(Request $request, int $person): RedirectResponse
    {
        $account = SignedIn::account($request);
        $draft = $this->draft($request);
        $candidates = $this->directory->duplicates($draft, $person);
        try {
            $refusal = $this->directory->change($person, $draft, $account);
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
        if ($refusal !== null) {
            self::refuse($refusal);
        }
        $this->warn($candidates);

        return to_route('people.show', $person);
    }

    public function archive(Request $request, int $person): RedirectResponse
    {
        $archived = (bool) Validator::make($request->all(), ['archived' => ['required', 'boolean']])->validate()['archived'];
        try {
            $this->directory->setArchived($person, $archived, SignedIn::account($request));
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __($archived ? 'directory.archived' : 'directory.restored')]);

        return to_route('people.show', $person);
    }

    private function form(?PersonDetails $details, ?int $person): Response
    {
        return Inertia::render('directory/PersonForm', [
            'person' => $details === null ? null : [
                'id' => $person,
                'number' => $details->number,
                'given' => $details->name->given,
                'family' => $details->name->family,
                'abbreviation' => $details->abbreviation,
                'colourTag' => $details->colourTag,
                'function' => $details->function,
                'profession' => $details->profession,
                'visibility' => $details->visibility->toArray(),
                'archived' => $details->archived,
                'groups' => $details->groups,
                'contact' => $details->contact?->toArray(),
            ],
            'groups' => array_values(array_map(fn (array $group): array => $group, array_filter(
                $this->names->choices(),
                static fn (array $group): bool => $group['active'] || in_array($group['id'], $details->groups ?? [], true),
            ))),
            'limits' => [
                'name' => Directory::NAME_LENGTH,
                'abbreviation' => Directory::ABBREVIATION_LENGTH,
                'text' => Directory::TEXT_LENGTH,
                'phone' => Directory::PHONE_LENGTH,
                'emails' => Directory::MAX_EMAILS,
            ],
        ]);
    }

    /**
     * A person as a row of a view and the head of the card; the contact details only when the
     * account may read them.
     *
     * @param  array<int, string>  $groupNames
     * @return array<string, mixed>
     */
    private function row(PersonDetails $person, array $groupNames): array
    {
        return [
            'id' => $person->id,
            'number' => $person->number,
            'name' => $person->name->display(),
            'given' => $person->name->given,
            'family' => $person->name->family,
            'abbreviation' => $person->abbreviation,
            'colourTag' => $person->colourTag,
            'function' => $person->function,
            'groups' => array_values(array_filter(array_map(static fn (int $group): ?string => $groupNames[$group] ?? null, $person->groups), is_string(...))),
            'visibility' => $person->visibility->toArray(),
            'archived' => $person->archived,
            'contact' => $person->contact?->toArray(),
        ];
    }

    private function draft(Request $request): PersonDraft
    {
        return new PersonDraft(
            self::text($request->input('given')),
            self::text($request->input('family')),
            self::nullable($request->input('abbreviation')),
            is_numeric($request->input('colourTag')) ? (int) $request->input('colourTag') : null,
            self::nullable($request->input('function')),
            self::nullable($request->input('profession')),
            self::contact($request),
            new Visibility($request->boolean('listInternally'), $request->boolean('listPublicly'), $request->boolean('showOnWebsite')),
            $request->boolean('archived'),
            self::ids($request->input('groups')),
        );
    }

    /** The contact details of a request, as the form and the own contact page send them. */
    public static function contact(Request $request): ContactDetails
    {
        $emails = $request->input('emails');

        return new ContactDetails(
            self::nullable($request->input('businessPhone')),
            self::nullable($request->input('privatePhone')),
            self::nullable($request->input('businessMobile')),
            self::nullable($request->input('privateMobile')),
            is_array($emails) ? array_values(array_map(static fn (mixed $email): string => is_string($email) ? $email : '', $emails)) : [],
        );
    }

    /** Turns a refusal into validation errors on its fields (NFR-SEC-026 criterion 3). */
    public static function refuse(PersonRefusal $refusal): never
    {
        throw ValidationException::withMessages(array_map(static fn ($problem): string => __($problem->message()), $refusal->problems));
    }

    /**
     * Names the persons the saved record resembles; the save went through (FR-DIR-026).
     *
     * @param  list<DuplicateCandidate>  $candidates
     */
    private function warn(array $candidates): void
    {
        if ($candidates === []) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('directory.saved')]);

            return;
        }
        Inertia::flash('toast', ['type' => 'warning', 'message' => __('directory.duplicates', [
            'names' => implode(', ', array_map(static fn (DuplicateCandidate $candidate): string => "{$candidate->name->display()} ({$candidate->number})", $candidates)),
        ])]);
    }

    /** @return array{key: string|null, name: string, function: string} */
    private function narrowing(Request $request): array
    {
        $key = self::text($request->query('n'));
        $kept = $key === '' ? null : $request->session()->get('directory.narrowing.'.$key);
        if (! is_array($kept)) {
            return ['key' => null, 'name' => '', 'function' => ''];
        }

        return ['key' => $key, 'name' => self::text($kept['name'] ?? ''), 'function' => self::text($kept['function'] ?? '')];
    }

    private function accountName(?int $account): ?string
    {
        $person = $account === null ? null : $this->accounts->find($account)?->personId;

        return $person === null ? null : $this->people->displayName($person);
    }

    /** The booking, result or directory view a card was opened from, and nothing else (FR-DIR-021, FR-LST-060). */
    private static function wayBack(mixed $from): ?string
    {
        return is_string($from) && strlen($from) <= 2000 && preg_match('#^/(bookings(/\\d+)?|lists/\\d+|search|search/advanced|people)(\\?[^\\s\\\\]*)?$#', $from) === 1 ? $from : null;
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', self::text($value));

        return array_values(array_unique(array_map(intval(...), array_filter($values, static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0))));
    }

    private static function nullable(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** A typed name or function, trimmed, with runs of white space as one space. */
    private static function typed(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', self::text($value)));
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
