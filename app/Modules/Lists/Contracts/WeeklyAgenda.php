<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** What the week view of an account shows when no list is chosen in it (FR-LST-023). */
final readonly class WeeklyAgenda
{
    public const string ALL = 'all';

    public const string MAIN = 'main';

    public const string LIST = 'list';

    /** @param ?int $list the list, for the choice `list` */
    public function __construct(public string $choice, public ?int $list = null) {}
}
