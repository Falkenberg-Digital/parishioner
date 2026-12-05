<?php

declare(strict_types=1);

namespace Tooling;

use RuntimeException;

/**
 * Read-only view of the pinned catalog (catalog.lock). The catalog is checked out into .catalog
 * by bin/catalog-fetch, which also writes .catalog/export.json with the catalog's own exporter.
 * Only identifiers, priorities, statuses, phases, owners and value lists are read; no prose is
 * copied into this repository (guardrails, "Repositories").
 */
final class Catalog
{
    /** @var array<string, array{id: string, priority: string, status: string, phase: ?string, owner: ?string}>|null */
    private ?array $requirements = null;

    /** @var array<string, string>|null */
    private ?array $decisions = null;

    /** @var array<string, mixed>|null */
    private ?array $export = null;

    public function __construct(private readonly string $root) {}

    public static function fromLock(string $projectRoot): self
    {
        $dir = Files::env('CATALOG_DIR', $projectRoot.'/.catalog');

        if (! is_file($dir.'/export.json')) {
            throw new RuntimeException("The pinned catalog is missing in {$dir}. Run `make catalog` (needs read access to the catalog repository).");
        }

        return new self($dir);
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * @return array<string, array{id: string, priority: string, status: string, phase: ?string, owner: ?string}>
     */
    public function requirements(): array
    {
        if ($this->requirements !== null) {
            return $this->requirements;
        }

        $this->requirements = [];
        foreach (Json::list($this->export(), 'requirements') as $row) {
            $id = Json::string($row, 'id');
            $this->requirements[$id] = [
                'id' => $id,
                'priority' => Json::string($row, 'priority'),
                'status' => Json::string($row, 'status'),
                'phase' => Json::nullableString($row, 'phase'),
                'owner' => Json::nullableString($row, 'owner'),
            ];
        }

        return $this->requirements;
    }

    /** @return list<string> */
    public function openQuestions(): array
    {
        return array_map(static fn (array $row): string => Json::string($row, 'id'), Json::list($this->export(), 'open_questions'));
    }

    /** @return list<string> phase ids in order */
    public function phases(): array
    {
        return array_map(static fn (array $row): string => Json::string($row, 'id'), Json::list($this->export(), 'phases'));
    }

    /**
     * @return array<string, list<string>> enumeration name => values
     */
    public function enumerations(): array
    {
        $result = [];
        foreach (Json::list($this->export(), 'enumerations') as $row) {
            $values = $row['values'] ?? [];
            $result[Json::string($row, 'name')] = array_values(array_map(
                static fn (mixed $v): string => is_array($v) ? (is_scalar($v['value'] ?? null) ? (string) $v['value'] : '') : (is_scalar($v) ? (string) $v : ''),
                is_array($values) ? $values : [],
            ));
        }

        return $result;
    }

    /**
     * Decision id => status, read from the frontmatter of every record.
     *
     * @return array<string, string>
     */
    public function decisions(): array
    {
        if ($this->decisions !== null) {
            return $this->decisions;
        }

        $this->decisions = [];
        foreach (Files::glob($this->root.'/decisions/adr-*.md') as $file) {
            $text = (string) file_get_contents($file);
            if (preg_match('/^id:\s*(ADR-\d{4})\s*$/m', $text, $id) === 1 && preg_match('/^status:\s*([a-z]+)/m', $text, $status) === 1) {
                $this->decisions[$id[1]] = $status[1];
            }
        }

        return $this->decisions;
    }

    /** @return list<string> */
    public function glossaryTerms(): array
    {
        $file = $this->root.'/requirements/glossary.md';
        $terms = [];
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        foreach ($lines === false ? [] : $lines as $line) {
            if (preg_match('/^\|\s*([^|]+?)\s*\|[^|]+\|\s*$/', $line, $m) === 1 && $m[1] !== 'Term' && ! str_starts_with($m[1], '---')) {
                $terms[] = $m[1];
            }
        }

        return $terms;
    }

    /** @return array<string, mixed> */
    private function export(): array
    {
        return $this->export ??= Json::read($this->root.'/export.json');
    }
}
