<?php

declare(strict_types=1);

namespace Tooling;

/**
 * modules.json: the module list and the allowed dependencies between modules (ADR-0014). Checks
 * the graph (guardrail B2) and generates the Deptrac rule set and the module documentation (D5).
 */
final class Modules
{
    public const array LAYERS = ['Contracts', 'Domain', 'Application', 'Infrastructure'];

    /**
     * @param  array<string, list<string>>  $uses  module => modules whose Contracts it may use
     * @param  array<string, array{readOnly: bool, optional: bool}>  $flags
     * @param  list<string>  $adapters
     * @param  list<string>  $shell  namespaces of the transitional shell layer
     */
    public function __construct(
        public readonly array $uses,
        public readonly array $flags,
        public readonly array $adapters,
        public readonly array $shell,
        public readonly string $decision,
    ) {}

    public static function load(string $file): self
    {
        $data = Json::read($file);
        $uses = [];
        $flags = [];
        foreach (Json::map($data, 'modules') as $name => $module) {
            $module = is_array($module) ? $module : [];
            $uses[$name] = Json::strings($module, 'uses');
            $flags[$name] = ['readOnly' => ($module['readOnly'] ?? false) === true, 'optional' => ($module['optional'] ?? false) === true];
        }

        return new self($uses, $flags, Json::strings($data, 'adapters'), Json::strings(Json::map($data, 'shell'), 'namespaces'), Json::string($data, 'decision'));
    }

    public function check(): Result
    {
        $result = new Result('B2 module graph (modules.json)');
        $result->metric('modules', count($this->uses));

        foreach ($this->uses as $module => $deps) {
            if (preg_match('/^[A-Z][A-Za-z]+$/', $module) !== 1) {
                $result->fail("Module name '{$module}' must be one StudlyCase word.");
            }
            foreach ($deps as $dep) {
                if (! isset($this->uses[$dep])) {
                    $result->fail("{$module} uses unknown module '{$dep}'.");
                } elseif ($dep === $module) {
                    $result->fail("{$module} lists itself.");
                } elseif ($this->flags[$dep]['optional']) {
                    $result->fail("{$module} uses optional module '{$dep}'; no module may depend on an optional module (ADR-0014 item 4).");
                }
            }
        }

        $cycle = $this->findCycle();
        if ($cycle !== null) {
            $result->fail('Dependency cycle: '.implode(' -> ', $cycle));
        }

        return $result;
    }

    /**
     * Depth-first search for a cycle; returns the cycle path or null.
     *
     * @return list<string>|null
     */
    public function findCycle(): ?array
    {
        $state = [];
        $stack = [];
        $visit = function (string $node) use (&$visit, &$state, &$stack): ?array {
            $state[$node] = 1;
            $stack[] = $node;
            foreach ($this->uses[$node] ?? [] as $next) {
                if (! isset($this->uses[$next])) {
                    continue;
                }
                if (($state[$next] ?? 0) === 1) {
                    $start = array_search($next, $stack, true);

                    return [...array_slice($stack, (int) $start), $next];
                }
                if (($state[$next] ?? 0) === 0) {
                    $found = $visit($next);
                    if ($found !== null) {
                        return $found;
                    }
                }
            }
            array_pop($stack);
            $state[$node] = 2;

            return null;
        };

        foreach (array_keys($this->uses) as $module) {
            if (($state[$module] ?? 0) === 0) {
                $cycle = $visit($module);
                if ($cycle !== null) {
                    /** @var list<string> $cycle */
                    return $cycle;
                }
            }
        }

        return null;
    }

    /**
     * Modules in dependency order: every module after the modules it uses.
     *
     * @return list<string>
     */
    public function order(): array
    {
        $order = [];
        $remaining = $this->uses;
        while ($remaining !== []) {
            $progress = false;
            foreach ($remaining as $module => $deps) {
                if (array_diff($deps, $order) === []) {
                    $order[] = $module;
                    unset($remaining[$module]);
                    $progress = true;
                }
            }
            if (! $progress) {
                return [...$order, ...array_keys($remaining)];
            }
        }

        return $order;
    }

    public function deptracYaml(): string
    {
        $layers = [];
        $rules = [];
        $framework = ['Framework'];
        $vendor = ['Vendor'];

        $layer = static function (string $name, string $regex) use (&$layers): void {
            $layers[] = "    - name: {$name}\n      collectors:\n        - type: classLike\n          value: '{$regex}'";
        };

        $io = ['FrameworkIo'];
        $layer('Platform', '^App\\\\Platform\\\\.*');
        $rules['Platform'] = [...$framework, ...$io, ...$vendor];

        $allContracts = [];
        foreach (array_keys($this->uses) as $module) {
            $allContracts[] = "{$module}Contracts";
        }

        foreach ($this->uses as $module => $deps) {
            foreach (self::LAYERS as $part) {
                $layer("{$module}{$part}", "^App\\\\Modules\\\\{$module}\\\\{$part}\\\\.*");
            }
            $foreign = array_map(static fn (string $d): string => "{$d}Contracts", $deps);
            $rules["{$module}Contracts"] = ['Platform', ...$foreign, ...$vendor];
            // Domain is plain PHP: no framework, no other layer (B3).
            $rules["{$module}Domain"] = ['Platform', ...$vendor];
            $rules["{$module}Application"] = ["{$module}Contracts", "{$module}Domain", 'Platform', ...$foreign, ...$framework, ...$vendor];
            // Only Infrastructure and Platform touch the database, queue, cache, files or mailer (B5).
            $rules["{$module}Infrastructure"] = ["{$module}Contracts", "{$module}Domain", "{$module}Application", 'Platform', ...$foreign, ...$framework, ...$io, ...$vendor];
        }

        foreach ($this->adapters as $adapter) {
            $layer("Adapter{$adapter}", "^App\\\\Adapters\\\\{$adapter}\\\\.*");
            $rules["Adapter{$adapter}"] = [...$allContracts, 'Platform', 'Shell', ...$framework, ...$vendor];
        }

        $shell = implode('|', array_map(static fn (string $ns): string => str_replace('\\', '\\\\', rtrim($ns, '\\')).'\\\\', $this->shell));
        $layer('Shell', "^({$shell}).*");
        $rules['Shell'] = [...$allContracts, 'Platform', ...$framework, ...$io, ...$vendor];

        $ioPattern = 'Illuminate\\\\(Database|Queue|Cache|Filesystem|Mail|Redis)\\\\|Illuminate\\\\Support\\\\Facades\\\\(DB|Queue|Cache|Storage|Mail|Redis|Schema)$';
        $layer('FrameworkIo', "^({$ioPattern}).*");
        $layer('Framework', "^(?!{$ioPattern})(Illuminate|Laravel|Inertia)\\\\.*");
        $layer('Vendor', '^(?!App\\\\|Database\\\\|Tests\\\\|Illuminate\\\\|Laravel\\\\|Inertia\\\\).+');

        $ruleset = [];
        foreach ($rules as $from => $to) {
            $ruleset[] = "    {$from}:\n".implode("\n", array_map(static fn (string $t): string => "      - {$t}", array_values(array_unique($to))));
        }

        return <<<YAML
# Generated by bin/generate from modules.json ({$this->decision}). Do not edit; gate D5 fails on any
# difference from a fresh generation.
deptrac:
  paths:
    - ./app
    - ./database
  exclude_files:
    - '#.*/database/migrations/.*#'
  layers:
{$this->join($layers)}
  ruleset:
{$this->join($ruleset)}

YAML;
    }

    public function markdown(): string
    {
        $rows = [];
        foreach ($this->order() as $module) {
            $deps = $this->uses[$module] === [] ? 'none' : implode(', ', $this->uses[$module]);
            $notes = [];
            if ($this->flags[$module]['readOnly']) {
                $notes[] = 'read-only';
            }
            if ($this->flags[$module]['optional']) {
                $notes[] = 'optional per tenant; no module may use it';
            }
            $rows[] = sprintf('| `%s` | %s | %s |', $module, $deps, $notes === [] ? '' : implode('; ', $notes));
        }

        $edges = [];
        foreach ($this->order() as $module) {
            foreach ($this->uses[$module] as $dep) {
                $edges[] = "    {$module} --> {$dep}";
            }
        }

        $adapters = implode(', ', array_map(static fn (string $a): string => "`{$a}`", $this->adapters));

        return <<<MD
# Modules

Generated by `bin/generate` from `modules.json` ({$this->decision}). Do not edit by hand.

Every module lives in `app/Modules/<Module>` with the layers `Contracts`, `Domain`, `Application`
and `Infrastructure`. Another module or an adapter imports only a module's `Contracts`. `Platform`
is used by every module and uses no module. Adapters: {$adapters}.

| Module | May use the contracts of | Notes |
|---|---|---|
{$this->join($rows)}

```mermaid
graph TD
{$this->join($edges)}
```

MD;
    }

    /** @param list<string> $lines */
    private function join(array $lines): string
    {
        return implode("\n", $lines);
    }
}
