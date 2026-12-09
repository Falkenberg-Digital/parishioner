<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * A named set of export options of one account (FR-USR-018, INT-EXP-025, ADR-0102 item 1, ADR-0103
 * item 11): the calendar feed format and the options of a file export, by the names of the export
 * form's fields, which this module keeps without reading them.
 */
final readonly class ExportProfile
{
    public function __construct(
        public int $id,
        public string $name,
        public FeedFormat $feedFormat,
        public bool $isDefault,
        /** @var array<string, bool|int|string|null> */
        public array $file = [],
    ) {}
}
