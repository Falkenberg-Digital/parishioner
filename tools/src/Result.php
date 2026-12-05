<?php

declare(strict_types=1);

namespace Tooling;

/** The outcome of one gate: its violations and the counts it reports in the build summary. */
final class Result
{
    /** @var list<string> */
    private array $violations = [];

    /** @var array<string, int|float|string> */
    private array $metrics = [];

    public function __construct(public readonly string $gate) {}

    public function fail(string $message): self
    {
        $this->violations[] = $message;

        return $this;
    }

    public function metric(string $name, int|float|string $value): self
    {
        $this->metrics[$name] = $value;

        return $this;
    }

    public function passed(): bool
    {
        return $this->violations === [];
    }

    /** @return list<string> */
    public function violations(): array
    {
        return $this->violations;
    }

    /** @return array<string, int|float|string> */
    public function metrics(): array
    {
        return $this->metrics;
    }

    public function render(): string
    {
        $lines = [sprintf('%s %s', $this->passed() ? 'PASS' : 'FAIL', $this->gate)];
        foreach ($this->metrics as $name => $value) {
            $lines[] = sprintf('     %s: %s', $name, (string) $value);
        }
        foreach ($this->violations as $violation) {
            $lines[] = '   - '.$violation;
        }

        return implode(PHP_EOL, $lines);
    }
}
