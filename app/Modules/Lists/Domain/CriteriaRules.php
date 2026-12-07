<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * What a tenant may change of an entry of the criteria catalog (FR-SRC-012, ADR-0076 item 4): its
 * operators narrow to a part of its type's set and its kinds to a part of the shipped kinds, never
 * to nothing and never beyond.
 */
final class CriteriaRules
{
    public const string NO_OPERATOR = 'no_operator';

    public const string UNKNOWN_OPERATOR = 'unknown_operator';

    public const string NO_KIND = 'no_kind';

    public const string UNKNOWN_KIND = 'unknown_kind';

    /**
     * Why a choice of operators and kinds is refused, or null.
     *
     * @param  list<string>  $typeOperators  the operator set of the entry's type
     * @param  list<string>  $shippedKinds
     * @param  list<string>  $operators
     * @param  list<string>  $kinds
     */
    public static function check(array $typeOperators, array $shippedKinds, array $operators, array $kinds): ?string
    {
        return match (true) {
            $operators === [] => self::NO_OPERATOR,
            array_diff($operators, $typeOperators) !== [] => self::UNKNOWN_OPERATOR,
            $kinds === [] => self::NO_KIND,
            array_diff($kinds, $shippedKinds) !== [] => self::UNKNOWN_KIND,
            default => null,
        };
    }

    /**
     * The operators or the kinds of an entry: the values of the stored choice that the whole set
     * has, in its order; the whole set when nothing is stored or nothing of it is left.
     *
     * @param  list<string>  $whole
     * @param  ?list<string>  $stored
     * @return list<string>
     */
    public static function offered(array $whole, ?array $stored): array
    {
        $kept = array_values(array_filter($whole, static fn (string $value): bool => in_array($value, $stored ?? [], true)));

        return $kept === [] ? $whole : $kept;
    }

    /**
     * What is stored for a choice: null when it is the whole set, so that an entry left as shipped
     * follows a later release.
     *
     * @param  list<string>  $chosen
     * @param  list<string>  $whole
     * @return ?list<string>
     */
    public static function stored(array $chosen, array $whole): ?array
    {
        $kept = array_values(array_filter($whole, static fn (string $value): bool => in_array($value, $chosen, true)));

        return $kept === $whole ? null : $kept;
    }
}
