<?php

declare(strict_types=1);

namespace Tests\Property\Modules\Accounts;

use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Domain\Grants;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

/**
 * The permission-evaluation property of phase P1 step 4 (ADR-0034 item 3): over random grants and
 * requests, a request is allowed exactly when the account is active and holds a grant of the
 * permission that reaches the record's parish, or the whole tenant for a record of no parish.
 */
#[CoversClass(Grants::class)]
final class GrantsPropertyTest extends TestCase
{
    use TestTrait;

    /** @return list<string> */
    private static function keys(): array
    {
        return array_map(static fn (Permission $permission): string => $permission->value, Permission::cases());
    }

    #[Requirement('NFR-SEC-011')]
    #[Requirement('NFR-SEC-013')]
    #[Requirement('NFR-SEC-014')]
    #[Requirement('FR-ADM-007')]
    public function test_a_request_is_allowed_exactly_when_a_grant_reaches_it(): void
    {
        $keys = self::keys();
        $grant = Generators::tuple(Generators::elements($keys), Generators::bool(), Generators::seq(Generators::choose(1, 6)));

        $this->limitTo(PropertyRuns::count())
            ->forAll(
                Generators::bool(),
                Generators::seq($grant),
                Generators::elements($keys),
                Generators::oneOf(Generators::constant(null), Generators::choose(1, 6)),
            )
            ->then(function (bool $active, array $generated, string $permission, ?int $parish): void {
                $grants = [];
                foreach ($generated as [$key, $wholeTenant, $parishes]) {
                    $grants[$key] = $wholeTenant ? [] : array_values(array_unique([...$parishes, 1]));
                }
                $reach = $grants[$permission] ?? null;
                $expected = $active && $reach !== null && ($reach === [] || ($parish !== null && in_array($parish, $reach, true)));
                $evaluation = new Grants($active, $grants);

                self::assertSame($expected, $evaluation->allows($permission, $parish));
                // Holding a permission somewhere is necessary for any request with it to pass.
                self::assertTrue(! $evaluation->allows($permission, $parish) || in_array($permission, $evaluation->held(), true));
                // Narrowing a grant never allows more.
                if ($reach !== null && $reach !== []) {
                    $narrower = new Grants($active, [...$grants, $permission => array_slice($reach, 0, 1)]);
                    self::assertTrue(! $narrower->allows($permission, $parish) || $evaluation->allows($permission, $parish));
                }
                // Withdrawing a grant denies every request with it.
                $withdrawn = $grants;
                unset($withdrawn[$permission]);
                self::assertFalse((new Grants($active, $withdrawn))->allows($permission, $parish));
            });
    }
}
