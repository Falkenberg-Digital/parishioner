<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Domain\ApprovalRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The states of an approval, how a decision is recorded and when a save resets it (ADR-0056). */
#[CoversClass(ApprovalRules::class)]
final class ApprovalRulesTest extends TestCase
{
    #[Requirement('FR-BKG-020')]
    #[Requirement('FR-BKG-019')]
    public function test_approval_is_needed_when_a_resource_needs_it_and_never_for_a_blocked_period(): void
    {
        self::assertTrue(ApprovalRules::needed(false, [false, true]));
        self::assertFalse(ApprovalRules::needed(false, [false, false]));
        self::assertFalse(ApprovalRules::needed(false, []));
        self::assertFalse(ApprovalRules::needed(true, [true]));
        self::assertSame(ApprovalRules::NOT_APPROVED, ApprovalRules::initial(true));
        self::assertSame(ApprovalRules::NOT_REQUIRED, ApprovalRules::initial(false));
    }

    /** @return iterable<string, array{bool, bool, bool, string}> */
    public static function decisions(): iterable
    {
        yield 'free' => [true, false, false, ApprovalRules::APPROVED];
        yield 'soft conflict' => [true, true, false, ApprovalRules::APPROVED_WITH_CONFLICT];
        yield 'soft conflict and tight turnaround' => [true, true, true, ApprovalRules::APPROVED_WITH_CONFLICT];
        yield 'tight turnaround' => [true, false, true, ApprovalRules::APPROVED_WITH_TIGHT_TURNAROUND];
        yield 'withheld' => [false, false, false, ApprovalRules::NOT_APPROVED];
        yield 'withheld over a conflict' => [false, true, true, ApprovalRules::NOT_APPROVED];
    }

    #[DataProvider('decisions')]
    #[Requirement('FR-BKG-020')]
    #[Requirement('FR-BKG-021')]
    public function test_a_decision_records_the_state_its_warnings_call_for(bool $approve, bool $soft, bool $tight, string $state): void
    {
        self::assertSame($state, ApprovalRules::decided($approve, $soft, $tight));
    }

    /** @return iterable<string, array{string, bool, bool, ?array{string, string}}> */
    public static function saves(): iterable
    {
        yield 'approved, span moved' => [ApprovalRules::APPROVED, true, true, [ApprovalRules::NOT_APPROVED, ApprovalRules::RESET]];
        yield 'approved with conflict, rooms changed' => [ApprovalRules::APPROVED_WITH_CONFLICT, true, true, [ApprovalRules::NOT_APPROVED, ApprovalRules::RESET]];
        yield 'approved with tight turnaround, moved' => [ApprovalRules::APPROVED_WITH_TIGHT_TURNAROUND, true, true, [ApprovalRules::NOT_APPROVED, ApprovalRules::RESET]];
        yield 'approved, text changed' => [ApprovalRules::APPROVED, true, false, null];
        yield 'not approved, moved' => [ApprovalRules::NOT_APPROVED, true, true, null];
        yield 'not approved, no longer needed' => [ApprovalRules::NOT_APPROVED, false, true, [ApprovalRules::NOT_REQUIRED, ApprovalRules::REQUIREMENT]];
        yield 'approved, no longer needed' => [ApprovalRules::APPROVED, false, false, [ApprovalRules::NOT_REQUIRED, ApprovalRules::REQUIREMENT]];
        yield 'not required, now needed' => [ApprovalRules::NOT_REQUIRED, true, true, [ApprovalRules::NOT_APPROVED, ApprovalRules::REQUIREMENT]];
        yield 'not required, still not needed' => [ApprovalRules::NOT_REQUIRED, false, true, null];
    }

    /** @param ?array{string, string} $expected */
    #[DataProvider('saves')]
    #[Requirement('FR-BKG-039')]
    #[Requirement('FR-BKG-020')]
    public function test_a_save_resets_an_approval_when_its_span_or_resources_changed(string $current, bool $needed, bool $touched, ?array $expected): void
    {
        self::assertSame($expected, ApprovalRules::follow($current, $needed, $touched));
    }

    #[Requirement('FR-BKG-039')]
    public function test_the_changes_that_reset_each_group(): void
    {
        self::assertSame(['start', 'rooms'], ApprovalRules::touched('rooms', ['start', 'rooms', 'equipment', 'title']));
        self::assertSame(['end', 'equipment'], ApprovalRules::touched('equipment', ['end', 'rooms', 'equipment']));
        self::assertSame([], ApprovalRules::touched('equipment', ['rooms', 'title']));
        self::assertSame([], ApprovalRules::touched('rooms', ['equipment', 'status']));
    }
}
