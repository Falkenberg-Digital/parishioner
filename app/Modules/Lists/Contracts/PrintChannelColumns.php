<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * The column set of each print channel (FR-PUB-053, ADR-0098 item 7): a list filed under a channel
 * shows these columns in its result instead of its own. A channel is named by its number in the
 * print channel catalog of Scheduling. Every change is audited.
 */
interface PrintChannelColumns
{
    /** @return ?list<string> the names of the attributes in their order, or null when the channel has no set of its own */
    public function of(int $channel): ?array;

    /**
     * Keeps the column set of a channel; null takes it back. Answers false when the columns are none,
     * more than a list may have, named twice or not attributes that can be a column.
     *
     * @param  ?list<string>  $columns
     */
    public function set(int $channel, ?array $columns): bool;
}
