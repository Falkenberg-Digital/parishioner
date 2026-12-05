<?php

declare(strict_types=1);

namespace Tooling;

/**
 * Ratchet: a threshold in guardrails.json is never loosened, and an exclusion list never grows,
 * unless the entry names a newer decision than before (guardrails, "Ratchet").
 */
final class Ratchet
{
    /** @param array<string, string> $catalogDecisions */
    public function __construct(private readonly array $catalogDecisions) {}

    /**
     * @param  array<string, mixed>  $base  guardrails.json on the main branch
     * @param  array<string, mixed>  $head  guardrails.json in this change
     */
    public function compare(array $base, array $head): Result
    {
        $result = new Result('Ratchet: thresholds only tighten');
        $baseThresholds = Json::map($base, 'thresholds');
        $headThresholds = Json::map($head, 'thresholds');

        foreach ($baseThresholds as $name => $old) {
            $old = is_array($old) ? $old : [];
            $new = $headThresholds[$name] ?? null;
            if (! is_array($new)) {
                $result->fail("Threshold {$name} was removed.");

                continue;
            }
            $lowerIsStricter = ($old['lowerIsStricter'] ?? false) === true;
            $oldValue = Json::number($old, 'value');
            $newValue = Json::number($new, 'value');
            $loosened = $lowerIsStricter ? $newValue > $oldValue : $newValue < $oldValue;
            if ($loosened && ! $this->isNewer(Json::nullableString($new, 'decision'), Json::nullableString($old, 'decision'))) {
                $result->fail(sprintf('Threshold %s loosened from %s to %s without a newer decision.', $name, (string) $oldValue, (string) $newValue));
            }
        }

        foreach (Json::map($head, 'exclusions') as $list => $entries) {
            $before = Json::list(Json::map($base, 'exclusions'), $list);
            $beforeKeys = array_map(static fn (array $e): string => json_encode($e, JSON_THROW_ON_ERROR), $before);
            foreach (is_array($entries) ? $entries : [] as $entry) {
                $entry = is_array($entry) ? $entry : [];
                if (in_array(json_encode($entry, JSON_THROW_ON_ERROR), $beforeKeys, true)) {
                    continue;
                }
                $decision = Json::nullableString($entry, 'decision');
                if (Json::nullableString($entry, 'reason') === null || ! $this->isNewer($decision, 'ADR-0007')) {
                    $result->fail("Exclusion list {$list} grows without a reason and a decision newer than ADR-0007.");
                }
            }
        }

        return $result->metric('thresholds', count($headThresholds));
    }

    private function isNewer(?string $decision, ?string $than): bool
    {
        if ($decision === null || ! in_array($this->catalogDecisions[$decision] ?? '', ['proposed', 'accepted'], true)) {
            return false;
        }

        return (int) substr($decision, 4) > ($than === null ? 0 : (int) substr($than, 4));
    }
}
