<?php

declare(strict_types=1);

namespace App\Modules\People\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\ContactDetails;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\DirectoryPage;
use App\Modules\People\Contracts\DirectoryQuery;
use App\Modules\People\Contracts\DirectorySort;
use App\Modules\People\Contracts\DirectoryView;
use App\Modules\People\Contracts\DuplicateCandidate;
use App\Modules\People\Contracts\PersonDetails;
use App\Modules\People\Contracts\PersonDraft;
use App\Modules\People\Contracts\PersonHistory;
use App\Modules\People\Contracts\PersonName;
use App\Modules\People\Contracts\PersonProblem;
use App\Modules\People\Contracts\PersonRefusal;
use App\Modules\People\Contracts\PublicChannel;
use App\Modules\People\Contracts\PublicPerson;
use App\Modules\People\Contracts\Visibility;
use App\Modules\People\Domain\DuplicateRules;
use App\Modules\People\Domain\PersonRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

/**
 * The directory on the `people`, `person_emails` and `person_group_members` tables of the current
 * tenant (ADR-0092). Contact details leave this class only for an account that may read them; the
 * audit trail names the fields a change touched, never a contact detail (FR-DIR-034).
 */
final readonly class DirectoryTable implements Directory
{
    private const string PEOPLE = 'people';

    private const string EMAILS = 'person_emails';

    private const string MEMBERS = 'person_group_members';

    /** The stored columns of a draft's attributes, by the draft's field names. */
    private const array COLUMNS = [
        'given' => 'first_name',
        'family' => 'last_name',
        'abbreviation' => 'abbreviation',
        'colourTag' => 'colour_tag',
        'function' => 'function_label',
        'profession' => 'published_profession',
        'businessPhone' => 'business_phone',
        'privatePhone' => 'private_phone',
        'businessMobile' => 'business_mobile',
        'privateMobile' => 'private_mobile',
        'listInternally' => 'list_internally',
        'listPublicly' => 'list_publicly',
        'showOnWebsite' => 'show_on_website',
        'archived' => 'archived',
    ];

    /** Accounts and permissions are resolved when needed, because the account store needs this module. */
    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private AuditTrail $audit,
        private PersonGroupTable $groups,
        private Container $container,
    ) {}

    public function page(DirectoryQuery $query, int $viewer): DirectoryPage
    {
        $size = max(1, min(self::MAX_PAGE_SIZE, $query->size));
        $maintains = $this->mayMaintain($viewer);
        $base = $this->db()->table(self::PEOPLE)->where('archived', $query->view === DirectoryView::Archive);
        if (! $maintains) {
            // A person not listed internally appears in no listing of people (FR-DIR-004).
            $base->where('list_internally', true);
        }
        self::narrow($base, $query);
        $total = $base->count();
        $page = max(1, min($query->page, max(1, intdiv($total + $size - 1, $size))));
        $direction = $query->descending ? 'desc' : 'asc';
        $rows = (clone $base);
        match ($query->sort) {
            DirectorySort::GivenName => $rows->orderBy('first_name', $direction),
            DirectorySort::Function => $rows->orderByRaw('function_label IS NULL')->orderBy('function_label', $direction),
            DirectorySort::Number => $rows->orderBy('number', $direction),
            DirectorySort::FamilyName => $rows->orderBy('last_name', $direction),
        };
        $rows = $rows->orderBy('last_name')->orderBy('first_name')->orderBy('number')
            ->forPage($page, $size)->get()->all();
        $rows = array_values(array_map(self::fields(...), $rows));

        return new DirectoryPage($this->seen($rows, $viewer, $maintains), $total, $page, $size);
    }

    public function details(int $person, int $viewer): ?PersonDetails
    {
        $row = $this->db()->table(self::PEOPLE)->where('id', $person)->first();

        return $row === null ? null : $this->seen([self::fields($row)], $viewer, $this->mayMaintain($viewer))[0];
    }

    public function mayMaintain(int $account): bool
    {
        return $this->permissions()->allows($account, Permission::MaintainDirectory);
    }

    public function mayReadContact(int $viewer, int $person): bool
    {
        if ($this->container->make(Accounts::class)->find($viewer)?->personId === $person) {
            return true;
        }

        return $this->contactReader($viewer)([$person])[$person] ?? false;
    }

    public function create(PersonDraft $draft, int $actor): int|PersonRefusal
    {
        $draft = PersonChecks::draft($draft);
        if ($draft instanceof PersonRefusal) {
            return $draft;
        }

        return $this->db()->transaction(function () use ($draft, $actor): int|PersonRefusal {
            $refusal = $this->refuseStored($draft, null);
            if ($refusal !== null) {
                return $refusal;
            }
            $now = $this->clock->now();
            $highest = $this->db()->table(self::PEOPLE)->lockForUpdate()->max('number');
            $id = self::int($this->db()->table(self::PEOPLE)->insertGetId([
                // The next number after the highest ever given: a person is never deleted, so no number comes back (FR-DIR-006).
                'number' => (is_numeric($highest) ? (int) $highest : 0) + 1,
                ...self::columns($draft),
                'created_by' => $actor,
                'updated_by' => $actor,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
            $this->storeEmails($id, $draft->contact->emails);
            $this->storeGroups($id, $draft->groups);
            $this->audit->record('people.added', 'person', $id, null, ['fields' => array_keys(array_filter(self::draftValues($draft), static fn (mixed $value): bool => $value !== null && $value !== false && $value !== []))]);

            return $id;
        });
    }

    public function change(int $person, PersonDraft $draft, int $actor): ?PersonRefusal
    {
        $draft = PersonChecks::draft($draft);
        if ($draft instanceof PersonRefusal) {
            $this->row($person);

            return $draft;
        }

        return $this->db()->transaction(function () use ($person, $draft, $actor): ?PersonRefusal {
            $before = $this->storedValues($this->row($person), $person);
            $refusal = $this->refuseStored($draft, $person);
            if ($refusal !== null) {
                return $refusal;
            }
            $changed = array_keys(array_filter(self::draftValues($draft), static fn (mixed $value, string $field): bool => $value !== $before[$field], ARRAY_FILTER_USE_BOTH));
            if ($changed === []) {
                return null;
            }
            $this->db()->table(self::PEOPLE)->where('id', $person)->update([...self::columns($draft), 'updated_by' => $actor, 'updated_at' => $this->clock->now()]);
            $this->storeEmails($person, $draft->contact->emails);
            $this->storeGroups($person, $draft->groups);
            $this->audit->record('people.changed', 'person', $person, null, ['fields' => $changed]);

            return null;
        });
    }

    public function changeContact(int $person, ContactDetails $contact, int $actor): ?PersonRefusal
    {
        $contact = PersonChecks::contact($contact);
        if ($contact instanceof PersonRefusal) {
            $this->row($person);

            return $contact;
        }
        $this->db()->transaction(function () use ($person, $contact, $actor): void {
            $row = $this->row($person);
            $before = $this->storedValues($row, $person);
            $after = [...$before, ...$contact->toArray()];
            $changed = array_keys(array_filter($after, static fn (mixed $value, string $field): bool => $value !== $before[$field], ARRAY_FILTER_USE_BOTH));
            if ($changed === []) {
                return;
            }
            $this->db()->table(self::PEOPLE)->where('id', $person)->update([
                'business_phone' => $contact->businessPhone,
                'private_phone' => $contact->privatePhone,
                'business_mobile' => $contact->businessMobile,
                'private_mobile' => $contact->privateMobile,
                'updated_by' => $actor,
                'updated_at' => $this->clock->now(),
            ]);
            $this->storeEmails($person, $contact->emails);
            $this->audit->record('people.contact-changed', 'person', $person, null, ['fields' => $changed]);
        });

        return null;
    }

    public function setArchived(int $person, bool $archived, int $actor): void
    {
        $this->db()->transaction(function () use ($person, $archived, $actor): void {
            if ((bool) $this->row($person)['archived'] === $archived) {
                return;
            }
            // Only the flag changes: memberships, bookings and absences stay as they are (FR-DIR-027, FR-DIR-028).
            $this->db()->table(self::PEOPLE)->where('id', $person)->update(['archived' => $archived, 'updated_by' => $actor, 'updated_at' => $this->clock->now()]);
            $this->audit->record($archived ? 'people.archived' : 'people.restored', 'person', $person);
        });
    }

    public function duplicates(PersonDraft $draft, ?int $except = null): array
    {
        $key = DuplicateRules::nameKey($draft->family, $draft->given);
        $emails = DuplicateRules::emailKeys(array_values(array_filter(array_map(static fn (string $email): string => trim($email), $draft->contact->emails), static fn (string $email): bool => $email !== '')));
        $byEmail = $emails === [] ? [] : array_flip(array_map(self::int(...), $this->db()->table(self::EMAILS)->whereIn($this->db()->raw('LOWER(address)'), $emails)->pluck('person_id')->all()));
        $candidates = [];
        foreach ($this->db()->table(self::PEOPLE)->orderBy('last_name')->orderBy('first_name')->orderBy('number')->get(['id', 'number', 'first_name', 'last_name'])->all() as $row) {
            $id = self::int($row->id);
            if ($id === $except) {
                continue;
            }
            $reason = match (true) {
                $key !== '' && DuplicateRules::nameKey(self::text($row->last_name), self::text($row->first_name)) === $key => DuplicateCandidate::BY_NAME,
                isset($byEmail[$id]) => DuplicateCandidate::BY_EMAIL,
                default => null,
            };
            if ($reason !== null) {
                $candidates[] = new DuplicateCandidate($id, self::int($row->number), new PersonName(self::text($row->first_name), self::text($row->last_name)), $reason);
            }
        }

        return $candidates;
    }

    public function published(PublicChannel $channel): array
    {
        $flag = match ($channel) {
            PublicChannel::PublicListing => 'list_publicly',
            PublicChannel::Website => 'show_on_website',
        };

        return array_values(array_map(
            static fn (object $row): PublicPerson => new PublicPerson(self::int($row->id), new PersonName(self::text($row->first_name), self::text($row->last_name)), self::nullableText($row->published_profession)),
            $this->db()->table(self::PEOPLE)->where('archived', false)->where($flag, true)
                ->orderBy('last_name')->orderBy('first_name')->orderBy('number')
                ->get(['id', 'first_name', 'last_name', 'published_profession'])->all(),
        ));
    }

    public function groupAddresses(int $group, int $viewer): array
    {
        $members = array_values(array_map(self::int(...), $this->db()->table(self::MEMBERS)->join(self::PEOPLE, 'people.id', '=', 'person_group_members.person_id')
            ->where('person_group_id', $group)->where('people.archived', false)
            ->orderBy('people.last_name')->orderBy('people.first_name')->pluck('people.id')->all()));
        $readable = $this->contactReader($viewer)($members);
        $own = $this->container->make(Accounts::class)->find($viewer)?->personId;
        $first = $this->emails($members);
        $addresses = [];
        foreach ($members as $member) {
            if (($readable[$member] ?? false) || $member === $own) {
                $address = $first[$member][0] ?? null;
                if ($address !== null) {
                    $addresses[] = $address;
                }
            }
        }

        return array_values(array_unique($addresses));
    }

    /**
     * The persons of the rows as the account may see them.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<PersonDetails>
     */
    private function seen(array $rows, int $viewer, bool $maintains): array
    {
        $ids = array_map(static fn (array $row): int => self::int($row['id']), $rows);
        $readable = $this->contactReader($viewer)($ids);
        $own = $this->container->make(Accounts::class)->find($viewer)?->personId;
        $emails = $this->emails($ids);
        $groups = [];
        foreach ($this->db()->table(self::MEMBERS)->whereIn('person_id', $ids)->orderBy('person_group_id')->get(['person_id', 'person_group_id'])->all() as $member) {
            $groups[self::int($member->person_id)][] = self::int($member->person_group_id);
        }
        $details = [];
        foreach ($rows as $row) {
            $id = self::int($row['id']);
            $details[] = new PersonDetails(
                $id,
                self::int($row['number']),
                new PersonName(self::text($row['first_name']), self::text($row['last_name'])),
                self::nullableText($row['abbreviation']),
                is_numeric($row['colour_tag']) ? (int) $row['colour_tag'] : null,
                self::nullableText($row['function_label']),
                self::nullableText($row['published_profession']),
                new Visibility((bool) $row['list_internally'], (bool) $row['list_publicly'], (bool) $row['show_on_website']),
                (bool) $row['archived'],
                $groups[$id] ?? [],
                ($readable[$id] ?? false) || $id === $own ? new ContactDetails(
                    self::nullableText($row['business_phone']),
                    self::nullableText($row['private_phone']),
                    self::nullableText($row['business_mobile']),
                    self::nullableText($row['private_mobile']),
                    $emails[$id] ?? [],
                ) : null,
                $maintains ? new PersonHistory(
                    is_numeric($row['created_by']) ? (int) $row['created_by'] : null,
                    self::instant($row['created_at']),
                    is_numeric($row['updated_by']) ? (int) $row['updated_by'] : null,
                    self::instant($row['updated_at']),
                ) : null,
            );
        }

        return $details;
    }

    /**
     * Who of the persons the account may read the contact details of, by the contact-data
     * permission: for the whole tenant, or for a parish of one of the person's groups
     * (NFR-PRIV-004 criterion 3).
     *
     * @return callable(list<int>): array<int, bool>
     */
    private function contactReader(int $viewer): callable
    {
        $permissions = $this->permissions();
        if ($permissions->allows($viewer, Permission::ViewContactData)) {
            return static function (array $people): array {
                $readable = [];
                foreach ($people as $person) {
                    $readable[self::int($person)] = true;
                }

                return $readable;
            };
        }
        if (! in_array(Permission::ViewContactData, $permissions->held($viewer), true)) {
            return static fn (array $people): array => [];
        }

        return function (array $people) use ($permissions, $viewer): array {
            $readable = [];
            $rows = $this->db()->table(self::MEMBERS)->join('person_groups', 'person_groups.id', '=', 'person_group_members.person_group_id')
                ->whereIn('person_group_members.person_id', $people)->whereNotNull('person_groups.parish_id')
                ->get(['person_group_members.person_id', 'person_groups.parish_id'])->all();
            $allowed = [];
            foreach ($rows as $row) {
                $parish = self::int($row->parish_id);
                $allowed[$parish] ??= $permissions->allows($viewer, Permission::ViewContactData, $parish);
                if ($allowed[$parish]) {
                    $readable[self::int($row->person_id)] = true;
                }
            }

            return $readable;
        };
    }

    /**
     * The e-mail addresses of the persons, in the order entered.
     *
     * @param  list<int>  $people
     * @return array<int, list<string>>
     */
    private function emails(array $people): array
    {
        $emails = [];
        foreach ($this->db()->table(self::EMAILS)->whereIn('person_id', $people)->orderBy('person_id')->orderBy('position')->get(['person_id', 'address'])->all() as $row) {
            $emails[self::int($row->person_id)][] = self::text($row->address);
        }

        return $emails;
    }

    /** Refuses an abbreviation another person holds and a group that does not exist (FR-DIR-007, FR-DIR-015). */
    private function refuseStored(PersonDraft $draft, ?int $person): ?PersonRefusal
    {
        $problems = [];
        if ($draft->abbreviation !== null && $this->db()->table(self::PEOPLE)->where('abbreviation', $draft->abbreviation)->when($person !== null, static fn (Builder $query): Builder => $query->where('id', '<>', $person))->exists()) {
            $problems['abbreviation'] = PersonProblem::AbbreviationTaken;
        }
        if (count($draft->groups) !== $this->db()->table('person_groups')->whereIn('id', $draft->groups)->count()) {
            $problems['groups'] = PersonProblem::UnknownGroup;
        }

        return $problems === [] ? null : new PersonRefusal($problems);
    }

    /** @param list<string> $emails */
    private function storeEmails(int $person, array $emails): void
    {
        $this->db()->table(self::EMAILS)->where('person_id', $person)->delete();
        $this->db()->table(self::EMAILS)->insert(array_map(
            static fn (string $address, int $position): array => ['person_id' => $person, 'position' => $position + 1, 'address' => $address],
            $emails,
            array_keys($emails),
        ));
    }

    /** @param list<int> $groups */
    private function storeGroups(int $person, array $groups): void
    {
        $sorted = $groups;
        sort($sorted);
        if ($this->groups->groupsOf($person) === $sorted) {
            return;
        }
        $this->db()->table(self::MEMBERS)->where('person_id', $person)->delete();
        $this->db()->table(self::MEMBERS)->insert(array_map(static fn (int $group): array => ['person_group_id' => $group, 'person_id' => $person], $sorted));
    }

    /** @return array<string, mixed> */
    private static function columns(PersonDraft $draft): array
    {
        $columns = [];
        foreach (self::draftValues($draft) as $field => $value) {
            if (isset(self::COLUMNS[$field])) {
                $columns[self::COLUMNS[$field]] = $value;
            }
        }

        return $columns;
    }

    /**
     * Every attribute of a draft by its field name, as compared to tell what changed.
     *
     * @return array<string, mixed>
     */
    private static function draftValues(PersonDraft $draft): array
    {
        $groups = $draft->groups;
        sort($groups);

        return [
            'given' => $draft->given,
            'family' => $draft->family,
            'abbreviation' => $draft->abbreviation,
            'colourTag' => $draft->colourTag,
            'function' => $draft->function,
            'profession' => $draft->profession,
            ...$draft->contact->toArray(),
            ...$draft->visibility->toArray(),
            'archived' => $draft->archived,
            'groups' => $groups,
        ];
    }

    /**
     * The stored attributes of a person by the draft's field names.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function storedValues(array $row, int $person): array
    {
        return [
            'given' => self::text($row['first_name']),
            'family' => self::text($row['last_name']),
            'abbreviation' => self::nullableText($row['abbreviation']),
            'colourTag' => is_numeric($row['colour_tag']) ? (int) $row['colour_tag'] : null,
            'function' => self::nullableText($row['function_label']),
            'profession' => self::nullableText($row['published_profession']),
            'businessPhone' => self::nullableText($row['business_phone']),
            'privatePhone' => self::nullableText($row['private_phone']),
            'businessMobile' => self::nullableText($row['business_mobile']),
            'privateMobile' => self::nullableText($row['private_mobile']),
            'emails' => $this->emails([$person])[$person] ?? [],
            'listInternally' => (bool) $row['list_internally'],
            'listPublicly' => (bool) $row['list_publicly'],
            'showOnWebsite' => (bool) $row['show_on_website'],
            'archived' => (bool) $row['archived'],
            'groups' => $this->groups->groupsOf($person),
        ];
    }

    /** Narrows by the start of a word of the name or the function, and by a group's direct members (FR-DIR-019). */
    private static function narrow(Builder $query, DirectoryQuery $narrowing): void
    {
        $name = PersonRules::text($narrowing->name);
        if ($name !== null) {
            $like = addcslashes($name, '%_\\');
            $query->where(static fn (Builder $where): Builder => $where
                ->where('last_name', 'like', $like.'%')->orWhere('last_name', 'like', '% '.$like.'%')->orWhere('last_name', 'like', '%-'.$like.'%')
                ->orWhere('first_name', 'like', $like.'%')->orWhere('first_name', 'like', '% '.$like.'%')
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like.'%'])
                ->orWhere('abbreviation', 'like', $like.'%'));
        }
        $function = PersonRules::text($narrowing->function);
        if ($function !== null) {
            $like = addcslashes($function, '%_\\');
            $query->where(static fn (Builder $where): Builder => $where->where('function_label', 'like', $like.'%')->orWhere('function_label', 'like', '% '.$like.'%'));
        }
        if ($narrowing->group !== null || $narrowing->view === DirectoryView::Grouped) {
            $query->whereExists(static fn (Builder $exists): Builder => $exists->from(self::MEMBERS)
                ->whereColumn('person_group_members.person_id', 'people.id')
                ->where('person_group_members.person_group_id', $narrowing->group ?? 0));
        }
    }

    /** @return array<string, mixed> */
    private function row(int $person): array
    {
        $row = $this->db()->table(self::PEOPLE)->where('id', $person)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('There is no such person.');
        }

        return self::fields($row);
    }

    private function permissions(): Permissions
    {
        return $this->container->make(Permissions::class);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private static function instant(mixed $value): DateTimeImmutable
    {
        return new DateTimeImmutable(is_string($value) ? $value : 'now', new DateTimeZone('UTC'));
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function nullableText(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The columns of a row by name.
     *
     * @return array<string, mixed>
     */
    private static function fields(object $row): array
    {
        $fields = [];
        foreach (get_object_vars($row) as $key => $value) {
            $fields[(string) $key] = $value;
        }

        return $fields;
    }
}
