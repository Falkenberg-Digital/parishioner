<?php

declare(strict_types=1);

namespace App\Modules\Lists\Infrastructure;

use App\Modules\Lists\Contracts\ColourAssignments;
use App\Modules\Lists\Contracts\ColourPalette;
use App\Modules\Lists\Contracts\ColourProblem;
use App\Platform\Audit\AuditTrail;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * The value colours of the current tenant (ADR-0088 item 1). Saving replaces the assignments of one
 * attribute in a transaction, audited in it (ADR-0035); a unique key on attribute and colour keeps
 * two values of one attribute from sharing a colour even with two writers.
 */
final readonly class ColourAssignmentTable implements ColourAssignments
{
    private const string TABLE = 'colour_assignments';

    public function __construct(private DatabaseManager $databases, private AuditTrail $audit) {}

    public function of(string $attribute): array
    {
        $tokens = [];
        foreach ($this->db()->table(self::TABLE)->where('attribute', $attribute)->orderBy('value')->get(['value', 'token']) as $row) {
            $value = is_scalar($row->value) ? (string) $row->value : '';
            $tokens[ctype_digit($value) ? (int) $value : $value] = is_numeric($row->token) ? (int) $row->token : 0;
        }

        return $tokens;
    }

    public function assign(string $attribute, array $tokens, array $forbidden = []): ?ColourProblem
    {
        $problem = ColourPalette::problem($tokens, $forbidden);
        if ($problem !== null) {
            return $problem;
        }
        ksort($tokens, SORT_STRING);

        return $this->db()->transaction(function () use ($attribute, $tokens): ?ColourProblem {
            $before = $this->of($attribute);
            ksort($before, SORT_STRING);
            if ($before === $tokens) {
                return null;
            }
            $this->db()->table(self::TABLE)->where('attribute', $attribute)->delete();
            $this->db()->table(self::TABLE)->insert(array_map(
                static fn (int|string $value, int $token): array => ['attribute' => $attribute, 'value' => (string) $value, 'token' => $token],
                array_keys($tokens),
                array_values($tokens),
            ));
            $this->audit->record('colours.changed', 'colour_attribute', $attribute, ['tokens' => $before], ['tokens' => $tokens]);

            return null;
        });
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
