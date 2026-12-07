<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

/**
 * The names the built-in lists show in the shipped languages, which no list of a user may take
 * (ADR-0079 item 5).
 */
interface BuiltInNames
{
    /**
     * @param  list<string>  $parishes  the names of the parishes
     * @return list<string>
     */
    public function all(array $parishes): array;
}
