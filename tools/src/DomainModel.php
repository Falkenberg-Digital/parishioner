<?php

declare(strict_types=1);

namespace Tooling;

/**
 * D2 / NFR-MNT-014: every PHP enumeration that implements a catalog value list carries
 * `#[CatalogEnumeration('<name>')]` and has exactly the catalog's values, in the catalog's order.
 */
final class DomainModel
{
    /**
     * @param  array<string, list<string>>  $catalogEnumerations
     * @param  array<string, string>  $allowedDifferences  "Enum name" => decision id (scope.json)
     */
    public function __construct(private readonly array $catalogEnumerations, private readonly array $allowedDifferences = []) {}

    /** @param array<string, string> $sources relative path => PHP source */
    public function check(array $sources): Result
    {
        $result = new Result('D2 enumerations match the catalog');
        $count = 0;
        foreach ($sources as $file => $php) {
            if (preg_match('/^\s*enum\s+\w+/m', $php) !== 1) {
                continue;
            }
            if (preg_match("/#\[CatalogEnumeration\('([^']+)'\)\]/", $php, $name) !== 1) {
                continue;
            }
            $count++;
            $catalog = $this->catalogEnumerations[$name[1]] ?? null;
            if ($catalog === null) {
                $result->fail("{$file}: catalog enumeration '{$name[1]}' does not exist.");

                continue;
            }
            preg_match_all("/^\s*case\s+\w+\s*=\s*'([^']*)'\s*;/m", $php, $cases);
            if ($cases[1] !== $catalog && ! isset($this->allowedDifferences[$name[1]])) {
                $result->fail(sprintf("%s: values [%s] differ from the catalog's '%s' [%s].", $file, implode(', ', $cases[1]), $name[1], implode(', ', $catalog)));
            }
        }

        return $result->metric('enumerations checked', $count)->metric('catalog enumerations', count($this->catalogEnumerations));
    }
}
