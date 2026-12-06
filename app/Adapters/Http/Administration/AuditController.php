<?php

declare(strict_types=1);

namespace App\Adapters\Http\Administration;

use App\Adapters\Http\CatalogNames;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tenant's audit trail for holders of administer tenant (ADR-0035 item 7): newest first, filtered
 * by account, action and time span (FR-ADM-034 criterion 1).
 */
final readonly class AuditController
{
    public const int PER_PAGE = 50;

    public const int LAST_PAGE = 10_000;

    public function __construct(private AuditTrail $audit, private Accounts $accounts, private People $people, private Parishes $parishes, private ResourceCatalog $resources, private BookingCatalogs $catalogs, private Bookings $bookings, private CatalogNames $catalogNames) {}

    public function index(Request $request): Response
    {
        $input = Validator::make($request->query(), [
            'account' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9.-]+$/'],
            'from' => ['nullable', 'integer', 'min:0'],
            'until' => ['nullable', 'integer', 'min:0'],
            // The page number is bounded; the page size is the system's (ADR-0042 item 6).
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::LAST_PAGE],
        ])->validate();
        $filter = new AuditFilter(
            self::int($input['account'] ?? null),
            is_string($input['action'] ?? null) && $input['action'] !== '' ? $input['action'] : null,
            self::instant($input['from'] ?? null),
            self::instant($input['until'] ?? null),
        );
        $page = self::int($input['page'] ?? null) ?? 1;
        $result = $this->audit->search($filter, $page, self::PER_PAGE);
        $usernames = [];
        foreach ($this->accounts->all() as $account) {
            $usernames[$account->id] = $account->username;
        }
        $names = ['parish' => [], 'region' => []];
        foreach ($this->parishes->all() as $parish) {
            $names['parish'][$parish->id] = $parish->name;
        }
        foreach ($this->parishes->regions() as $region) {
            $names['region'][$region->id] = $region->name;
        }
        $names += $this->resourceNames();

        return Inertia::render('admin/Audit', [
            'records' => array_map(fn (AuditRecord $record): array => [
                'id' => $record->id,
                'occurredAt' => $record->occurredAt->getTimestamp(),
                'action' => $record->action,
                'actor' => $record->actorAccount === null ? $record->actorLabel : ($usernames[$record->actorAccount] ?? self::deleted($record->actorAccount)),
                'subject' => $this->subject($record, $usernames, $names),
                'before' => $record->before,
                'after' => $record->after,
                'channel' => $record->channel->value,
                'address' => $record->address,
            ], $result->records),
            'total' => $result->total,
            'page' => $page,
            'perPage' => self::PER_PAGE,
            'filters' => [
                'account' => $filter->actorAccount,
                'action' => $filter->action,
                'from' => $filter->from?->getTimestamp(),
                'until' => $filter->until?->getTimestamp(),
            ],
            'accounts' => array_map(static fn (AccountSummary $account): array => ['id' => $account->id, 'username' => $account->username], $this->accounts->all()),
            'actions' => $this->audit->actions(),
        ]);
    }

    /**
     * The names of the resource catalog's records as the audit trail shows them (ADR-0047 item 11):
     * a room by its short code, a coupling by its two rooms.
     *
     * @return array<string, array<int, string>>
     */
    private function resourceNames(): array
    {
        $names = ['building' => [], 'group' => [], 'room' => [], 'equipment' => [], 'coupling' => [], 'role' => [], 'service' => []];
        foreach ($this->resources->buildings() as $building) {
            $names['building'][$building->id] = $building->name;
        }
        foreach ($this->resources->groups() as $group) {
            $names['group'][$group->id] = $group->name ?? __('resources.equipment_group');
        }
        foreach ($this->resources->rooms() as $room) {
            $names['room'][$room->id] = $room->shortCode;
        }
        foreach ($this->resources->equipment() as $piece) {
            $names['equipment'][$piece->id] = $piece->name;
        }
        foreach ($this->resources->couplings() as $coupling) {
            $names['coupling'][$coupling->id] = ($names['room'][$coupling->blockingRoomId] ?? '?').' → '.($names['room'][$coupling->blockedRoomId] ?? '?');
        }

        foreach (CatalogKind::cases() as $kind) {
            foreach ($this->catalogs->entries($kind) as $entry) {
                $names[$kind->value][$entry->id] = $this->catalogNames->of($entry);
            }
        }

        return $names;
    }

    /**
     * An account by its username, a person, parish, region or resource by its name; an account
     * that was deleted by its number (ADR-0037 item 5).
     *
     * @param  array<int, string>  $usernames
     * @param  array<string, array<int, string>>  $names
     */
    private function subject(AuditRecord $record, array $usernames, array $names): ?string
    {
        if (! is_numeric($record->subjectId)) {
            return $record->subjectId;
        }
        $id = (int) $record->subjectId;

        return match ($record->subjectType) {
            'account' => $usernames[$id] ?? self::deleted($id),
            'person' => $this->people->displayName($id) ?? $record->subjectId,
            'booking' => $this->bookings->find($id)->title ?? $record->subjectId,
            default => $names[$record->subjectType][$id] ?? $record->subjectId,
        };
    }

    private static function deleted(int $account): string
    {
        return __('admin.audit.deleted_account', ['id' => (string) $account]);
    }

    private static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function instant(mixed $value): ?DateTimeImmutable
    {
        return is_numeric($value) ? new DateTimeImmutable('@'.(int) $value) : null;
    }
}
