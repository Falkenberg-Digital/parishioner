<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\TranslatedNames;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\ListGroup;
use App\Modules\Lists\Contracts\ListGroupDefault;
use App\Modules\Lists\Contracts\ListGroups;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\People\Contracts\People;

/**
 * What a reader sees of a saved list beside its definition (ADR-0079 items 1 and 5): its name in
 * the reader's language, its owner and the group it is filed under.
 */
final class ListNames
{
    public const string TYPE = 'saved_list';

    private const string GROUP = 'list_group';

    /** @var ?array<int, string> the parishes by id, read once per request */
    private ?array $parishes = null;

    /** @var ?list<ListGroup> */
    private ?array $groups = null;

    public function __construct(
        private readonly TranslatedNames $names,
        private readonly Parishes $parishCatalog,
        private readonly Accounts $accounts,
        private readonly People $people,
        private readonly ListGroups $listGroups,
    ) {}

    /** The name of a list: of a built-in one the shipped name in the reader's language. */
    public function of(SavedList $list): string
    {
        if ($list->builtIn === null) {
            return $this->names->resolve(self::TYPE, $list->id, $list->name)['text'];
        }
        $this->parishes ??= array_column($this->parishCatalog->all(), 'name', 'id');
        $text = __('lists.builtin.'.$list->builtIn->value, ['parish' => $this->parishes[$list->parish ?? 0] ?? '']);

        return is_string($text) ? $text : $list->builtIn->value;
    }

    /** The person who owns the list; null for a built-in list and for one whose owner is gone. */
    public function owner(SavedList $list): ?string
    {
        $account = $list->owner === null ? null : $this->accounts->find($list->owner);

        return $account === null ? null : ($this->people->displayName($account->personId) ?? $account->username);
    }

    /**
     * The groups in their order, with the name a reader sees; `other` is where a list without a
     * group, or of a deactivated group, is shown (FR-LST-025).
     *
     * @return list<array{id: int, name: string, active: bool, other: bool}>
     */
    public function groups(): array
    {
        $this->groups ??= $this->listGroups->groups();

        return array_map(function (ListGroup $group): array {
            $shipped = $group->default === null ? '' : __('list_groups.default.'.$group->default->value);

            return [
                'id' => $group->id,
                'name' => $this->names->resolve(self::GROUP, $group->id, $group->name, is_string($shipped) ? $shipped : '')['text'],
                'active' => $group->active,
                'other' => $group->default === ListGroupDefault::Other,
            ];
        }, $this->groups);
    }

    /** The group a list is shown under. */
    public function groupOf(SavedList $list): int
    {
        $other = 0;
        $shown = null;
        foreach ($this->groups() as $group) {
            if ($group['other']) {
                $other = $group['id'];
            }
            if ($group['id'] === $list->group && $group['active']) {
                $shown = $group['id'];
            }
        }

        return $shown ?? $other;
    }
}
