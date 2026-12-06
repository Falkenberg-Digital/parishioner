<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * The parishes and regions of the current tenant (ADR-0034 item 2, ADR-0039): a flat list of
 * parishes, each in at most one region. Every change is audited. A method that names a parish or
 * region that does not exist throws InvalidArgumentException.
 */
interface Parishes
{
    /** The longest name of a parish or region (ADR-0039 item 2). */
    public const int NAME_LENGTH = 100;

    /** The longest short code of a parish (ADR-0039 item 5). */
    public const int SHORT_CODE_LENGTH = 10;

    /** @return list<ParishSummary> in display order, then by name */
    public function all(): array;

    /** @return list<RegionSummary> in display order, then by name */
    public function regions(): array;

    /** Adds an active parish at the end of the order and returns its identifier, or the problem. */
    public function add(string $name, string $shortCode, ?int $region = null): int|ParishProblem;

    /** Renames a parish and puts it into a region or none; the short code never changes (ADR-0039 item 5). */
    public function change(int $parish, string $name, ?int $region): ?ParishProblem;

    /** Deactivates or reactivates a parish; the last active parish stays active (ADR-0039 item 6). */
    public function setActive(int $parish, bool $active): ?ParishProblem;

    /** Moves a parish one place earlier (-1) or later (1) in the order. */
    public function move(int $parish, int $step): void;

    /** Adds an active region at the end of the order and returns its identifier, or the problem. */
    public function addRegion(string $name): int|ParishProblem;

    public function renameRegion(int $region, string $name): ?ParishProblem;

    public function setRegionActive(int $region, bool $active): void;

    /** Moves a region one place earlier (-1) or later (1) in the order. */
    public function moveRegion(int $region, int $step): void;
}
