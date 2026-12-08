<?php

declare(strict_types=1);

namespace App\Adapters\Http\Absences;

use App\Adapters\Http\Administration\StaffGroupsController;
use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\ParishSummary;
use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceDraft;
use App\Modules\People\Contracts\AbsenceProblem;
use App\Modules\People\Contracts\AbsenceReach;
use App\Modules\People\Contracts\AbsenceRecord;
use App\Modules\People\Contracts\AbsenceRefusal;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\People;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\SetupEntry;
use App\Modules\People\Contracts\SetupKind;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The absence view and the form of one absence (FR-ABS-009 to FR-ABS-012, FR-ABS-017 to FR-ABS-024,
 * FR-ABS-030, ADR-0093 items 3, 4 and 6). The view shows the staff groups its address chooses that
 * the reader may read, as a month calendar or as a yearly list; the People module answers only
 * what the reader may read and refuses what the reader may not keep.
 */
final readonly class AbsencesController
{
    public function __construct(
        private AbsenceBook $book,
        private AbsenceSetup $setup,
        private CalendarDays $days,
        private Parishes $parishes,
        private Regional $regional,
        private Clock $clock,
        private Accounts $accounts,
        private People $people,
    ) {}

    public function index(Request $request): Response
    {
        $account = SignedIn::account($request);
        $reach = $this->book->reach($account);
        $today = $this->today();
        $offered = array_values(array_filter($this->setup->entries(SetupKind::StaffGroup), static fn (SetupEntry $entry): bool => $reach->reads($entry->id)));
        $readable = array_map(static fn (SetupEntry $entry): int => $entry->id, $offered);
        $shown = $this->shown($request->query('groups'), $readable, $reach);
        $view = $request->query('view') === 'year' ? 'year' : 'month';
        $month = self::month($request->query('month')) ?? substr($today, 0, 7);
        $year = self::year($request->query('year')) ?? substr($today, 0, 4);
        $archived = $request->query('archived') === '1';
        if ($view === 'month') {
            // The days of the month and the weeks around it the grid shows.
            $first = (new DateTimeImmutable($month.'-01'))->modify('-6 days')->format('Y-m-d');
            $last = (new DateTimeImmutable($month.'-01'))->modify('last day of this month')->modify('+6 days')->format('Y-m-d');
        } else {
            [$first, $last] = [$year.'-01-01', $year.'-12-31'];
        }
        $records = $shown === [] ? [] : $this->book->between($shown, $first, $last, $account);

        return Inertia::render('absences/Absences', [
            'state' => [
                'view' => $view,
                'month' => $month,
                'year' => $year,
                'groups' => $request->query('groups') === 'none' ? 'none' : implode(',', $shown),
                'all' => $request->query('all') === '1',
                'archived' => $archived,
            ],
            'today' => $today,
            'offered' => array_map(static fn (SetupEntry $entry): array => ['id' => $entry->id, 'name' => StaffGroupsController::shown($entry), 'active' => $entry->active], $offered),
            'shown' => $shown,
            'absences' => array_map(static fn (AbsenceRecord $record): array => self::record($record, $reach), $records),
            'members' => $view === 'year' ? self::members($this->book->members($shown, $archived, $account)) : [],
            'entries' => $view === 'month' ? $this->entries($first, $last) : [],
            'mayRecord' => $reach->kept !== [] || ($reach->person !== null && $reach->own !== []),
        ]);
    }

    public function create(Request $request): Response
    {
        $reach = $this->book->reach(SignedIn::account($request));
        $group = $request->query('group');

        return $this->form($reach, SignedIn::account($request), null, is_numeric($group) ? (int) $group : null);
    }

    public function store(Request $request): RedirectResponse
    {
        $draft = $this->draft($request);
        $recorded = $this->book->record($draft, SignedIn::account($request));
        if ($recorded instanceof AbsenceRefusal) {
            self::refuse($recorded);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('absences.recorded')]);

        return $this->back($request, $draft);
    }

    public function edit(Request $request, int $absence): Response
    {
        $account = SignedIn::account($request);
        $record = $this->book->find($absence, $account) ?? throw new NotFoundHttpException;
        $reach = $this->book->reach($account);
        if (! $reach->keeps($record->group, $record->person)) {
            throw new AccessDeniedHttpException;
        }

        return $this->form($reach, $account, $record, $record->group);
    }

    public function update(Request $request, int $absence): RedirectResponse
    {
        $draft = $this->draft($request);
        try {
            $refusal = $this->book->change($absence, $draft, SignedIn::account($request));
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
        if ($refusal !== null) {
            self::refuse($refusal);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('absences.saved')]);

        return $this->back($request, $draft);
    }

    public function destroy(Request $request, int $absence): RedirectResponse
    {
        try {
            $withdrawn = $this->book->withdraw($absence, SignedIn::account($request));
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException;
        }
        if (! $withdrawn) {
            throw new AccessDeniedHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('absences.withdrawn')]);

        return to_route('absences.index', self::way($request));
    }

    /** The form of a new or a stored absence, with the groups, persons and types to choose from. */
    private function form(AbsenceReach $reach, int $account, ?AbsenceRecord $record, ?int $group): Response
    {
        $kept = array_values(array_unique([...$reach->kept, ...$reach->own]));
        $groups = array_values(array_filter(
            $this->setup->entries(SetupKind::StaffGroup),
            static fn (SetupEntry $entry): bool => in_array($entry->id, $kept, true) && ($entry->active || $entry->id === $record?->group),
        ));
        if ($groups === []) {
            throw new AccessDeniedHttpException;
        }
        $ids = array_map(static fn (SetupEntry $entry): int => $entry->id, $groups);
        $members = $this->book->members($ids, false, $account);
        if ($record !== null && ! isset($members[$record->group][$record->person])) {
            $members[$record->group][$record->person] = new PersonName($record->name, '');
        }
        // In a group the reader does not keep, only their own person can be chosen (ADR-0093 item 3).
        foreach ($ids as $id) {
            if (! in_array($id, $reach->kept, true)) {
                $members[$id] = array_filter($members[$id] ?? [], static fn (int $person): bool => $person === $reach->person, ARRAY_FILTER_USE_KEY);
            }
        }

        return Inertia::render('absences/AbsenceForm', [
            'absence' => $record === null ? null : self::record($record, $reach) + [
                'recordedBy' => $this->who($record->recordedBy),
                'recordedAt' => $record->recordedAt,
                'changedBy' => $this->who($record->changedBy),
                'changedAt' => $record->changedAt,
            ],
            'groups' => array_map(static fn (SetupEntry $entry): array => ['id' => $entry->id, 'name' => StaffGroupsController::shown($entry)], $groups),
            'members' => self::members($members),
            'types' => array_values(array_map(
                static fn (SetupEntry $entry): array => ['id' => $entry->id, 'name' => StaffGroupsController::shown($entry)],
                array_filter($this->setup->entries(SetupKind::AbsenceType), static fn (SetupEntry $entry): bool => $entry->active || $entry->id === $record?->type),
            )),
            'group' => in_array($group, $ids, true) ? $group : $ids[0],
            'person' => $reach->person,
            'limits' => ['ranges' => AbsenceBook::RANGES],
        ]);
    }

    private function draft(Request $request): AbsenceDraft
    {
        $input = Validator::make($request->all(), [
            'group' => ['required', 'integer'],
            'person' => ['required', 'integer'],
            'type' => ['required', 'integer'],
            'ranges' => ['required', 'array', 'max:'.AbsenceBook::RANGES],
            'ranges.*.first' => ['required', 'date_format:Y-m-d'],
            'ranges.*.last' => ['required', 'date_format:Y-m-d'],
        ])->validate();
        $ranges = [];
        foreach (is_array($input['ranges'] ?? null) ? $input['ranges'] : [] as $range) {
            $range = is_array($range) ? $range : [];
            $ranges[] = [self::text($range['first'] ?? null), self::text($range['last'] ?? null)];
        }

        return new AbsenceDraft(self::int($input['person'] ?? null), self::int($input['group'] ?? null), self::int($input['type'] ?? null), $ranges);
    }

    /** Turns a refusal into validation errors on its fields; a refusal to keep it is forbidden. */
    private static function refuse(AbsenceRefusal $refusal): never
    {
        if (in_array(AbsenceProblem::NotAllowed, $refusal->problems, true)) {
            throw new AccessDeniedHttpException;
        }
        $messages = [];
        foreach ($refusal->problems as $field => $problem) {
            $messages[$field] = __($problem->message());
        }
        throw ValidationException::withMessages($messages);
    }

    /** Back to the month of the absence in the view of its group, or to the view the form came from. */
    private function back(Request $request, AbsenceDraft $draft): RedirectResponse
    {
        $way = self::way($request);

        return to_route('absences.index', $way !== [] ? $way : ['groups' => (string) $draft->group, 'month' => substr($draft->ranges[0][0] ?? $this->today(), 0, 7)]);
    }

    /**
     * The address of the view a form came from, as `from`; only an address of the absence view.
     *
     * @return array<string, string>
     */
    private static function way(Request $request): array
    {
        $from = $request->input('from');
        if (! is_string($from) || ! str_starts_with($from, '/absences?')) {
            return [];
        }
        parse_str((string) parse_url($from, PHP_URL_QUERY), $query);
        $way = [];
        foreach (['view', 'month', 'year', 'groups', 'all', 'archived'] as $key) {
            if (is_string($query[$key] ?? null)) {
                $way[$key] = $query[$key];
            }
        }

        return $way;
    }

    /**
     * The groups the view shows: those its address names that the reader may read, or with no
     * choice the groups of the reader's person, else the first readable one (ADR-0093 item 6).
     *
     * @param  list<int>  $readable
     * @return list<int>
     */
    private function shown(mixed $asked, array $readable, AbsenceReach $reach): array
    {
        if ($asked === 'none') {
            return [];
        }
        if (is_string($asked) && $asked !== '') {
            $ids = array_map(intval(...), array_filter(explode(',', $asked), is_numeric(...)));

            return array_values(array_filter($readable, static fn (int $group): bool => in_array($group, $ids, true)));
        }
        $own = array_values(array_filter($readable, static fn (int $group): bool => in_array($group, $reach->own, true)));

        return $own !== [] ? $own : array_slice($readable, 0, 1);
    }

    /**
     * The calendar day entries of the days, by date (FR-ABS-009 criterion 3).
     *
     * @return array<string, list<string>>
     */
    private function entries(string $first, string $last): array
    {
        $dates = [];
        for ($day = new DateTimeImmutable($first); $day->format('Y-m-d') <= $last; $day = $day->modify('+1 day')) {
            $dates[] = $day->format('Y-m-d');
        }

        return $this->days->labels($dates, CalendarDayKind::cases(), array_map(static fn (ParishSummary $parish): int => $parish->id, $this->parishes->all()));
    }

    /** @return array{id: int, person: int, name: string, group: int, type: int, typeName: string, ranges: list<array{0: string, 1: string}>, keeps: bool} */
    private static function record(AbsenceRecord $record, AbsenceReach $reach): array
    {
        return [
            'id' => $record->id,
            'person' => $record->person,
            'name' => $record->name,
            'group' => $record->group,
            'type' => $record->type,
            'typeName' => $record->typeLabel,
            'ranges' => $record->ranges,
            'keeps' => $reach->keeps($record->group, $record->person),
        ];
    }

    /**
     * @param  array<int, array<int, PersonName>>  $members
     * @return list<array{group: int, people: list<array{id: int, name: string}>}>
     */
    private static function members(array $members): array
    {
        $groups = [];
        foreach ($members as $group => $people) {
            $groups[] = ['group' => $group, 'people' => array_map(static fn (int $id, PersonName $name): array => ['id' => $id, 'name' => $name->display()], array_keys($people), array_values($people))];
        }

        return $groups;
    }

    /** The name of the account that recorded or changed an absence (FR-ABS-030). */
    private function who(?int $account): string
    {
        $summary = $account === null ? null : $this->accounts->find($account);
        if ($summary === null) {
            return '–';
        }

        return $this->people->displayName($summary->personId) ?? $summary->username;
    }

    private function today(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone($this->regional->current()->timeZone))->format('Y-m-d');
    }

    private static function month(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1 ? $value : null;
    }

    private static function year(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}$/', $value) === 1 ? $value : null;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
