<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Lists\Contracts\ColourAssignments;
use App\Modules\Lists\Contracts\ColourPalette;
use App\Modules\Lists\Contracts\ColourProblem;
use App\Modules\Lists\Infrastructure\ColourAssignmentTable;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The value colours of a tenant (FR-CAL-011, ADR-0088 items 1 and 3). */
#[CoversClass(ColourAssignmentTable::class)]
#[CoversClass(ListsServiceProvider::class)]
#[UsesClass(ColourPalette::class)]
final class ColourAssignmentTableTest extends TestCase
{
    use TenantDatabases;

    private ColourAssignments $colours;

    protected function setUp(): void
    {
        parent::setUp();
        $this->colours = $this->app->make(ColourAssignments::class);
    }

    /** @return list<array{string, ?string, mixed, mixed}> */
    private function audited(): array
    {
        $records = array_filter($this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records, static fn (AuditRecord $record): bool => str_starts_with($record->action, 'colours.'));

        return array_values(array_reverse(array_map(static fn (AuditRecord $record): array => [$record->action, $record->subjectId, $record->before, $record->after], $records)));
    }

    #[Requirement('FR-CAL-011')]
    public function test_assignments_are_kept_per_attribute_and_replaced_as_a_whole(): void
    {
        self::assertSame([], $this->colours->of('booking_kind'));
        self::assertNull($this->colours->assign('booking_kind', ['rental' => 7, 'event' => 2]));
        self::assertNull($this->colours->assign('status', ['confirmed' => 7]));
        self::assertSame(['event' => 2, 'rental' => 7], $this->colours->of('booking_kind'));
        self::assertSame(['confirmed' => 7], $this->colours->of('status'));
        // Numeric values come back as the result view keys them.
        self::assertNull($this->colours->assign('room', [12 => 3]));
        self::assertSame([12 => 3], $this->colours->of('room'));

        // A value left out becomes automatic again; an unchanged save is not audited.
        self::assertNull($this->colours->assign('booking_kind', ['event' => 2]));
        self::assertNull($this->colours->assign('booking_kind', ['event' => 2]));
        self::assertSame(['event' => 2], $this->colours->of('booking_kind'));
        self::assertSame([
            ['colours.changed', 'booking_kind', ['tokens' => []], ['tokens' => ['event' => 2, 'rental' => 7]]],
            ['colours.changed', 'status', ['tokens' => []], ['tokens' => ['confirmed' => 7]]],
            ['colours.changed', 'room', ['tokens' => []], ['tokens' => [12 => 3]]],
            ['colours.changed', 'booking_kind', ['tokens' => ['event' => 2, 'rental' => 7]], ['tokens' => ['event' => 2]]],
        ], $this->audited());
    }

    #[Requirement('FR-CAL-011')]
    #[Requirement('FR-CAL-009')]
    public function test_a_colour_that_makes_values_indistinguishable_is_refused_and_nothing_changes(): void
    {
        self::assertNull($this->colours->assign('booking_kind', ['event' => 1]));
        self::assertSame(ColourProblem::SameColour, $this->colours->assign('booking_kind', ['event' => 2, 'rental' => 2]));
        self::assertSame(ColourProblem::Unknown, $this->colours->assign('booking_kind', ['event' => 9]));
        self::assertSame(ColourProblem::BookingKind, $this->colours->assign('calendar_day', ['public_holiday' => 1], [1, 2, 3]));
        self::assertSame(['event' => 1], $this->colours->of('booking_kind'));
        self::assertSame([], $this->colours->of('calendar_day'));
        self::assertCount(1, $this->audited());

        // The table refuses a second value in one colour even past the check.
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('colour_assignments')->insert(['attribute' => 'booking_kind', 'value' => 'rental', 'token' => 1]);
    }
}
