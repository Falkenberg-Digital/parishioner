<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/**
 * The register of translatable fields (ADR-0060 item 5, guardrail U10). Each module adds its fields
 * when it boots; Platform knows no module.
 */
final class TranslatableFields
{
    /** @var array<string, TranslatableField> */
    private array $fields = [];

    public function add(TranslatableField $field): void
    {
        $this->fields[$field->type.'.'.$field->field] = $field;
    }

    public function find(string $type, string $field): ?TranslatableField
    {
        return $this->fields[$type.'.'.$field] ?? null;
    }

    /** @return list<TranslatableField> */
    public function all(): array
    {
        return array_values($this->fields);
    }
}
