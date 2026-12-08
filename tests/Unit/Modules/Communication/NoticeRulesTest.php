<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Communication;

use App\Modules\Communication\Domain\NoticeRules;
use App\Modules\Communication\Domain\ReleaseNoteCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** Who a change notifies and what each recipient may read of it (ADR-0096 items 2 to 4, 6, 8 and 11). */
#[CoversClass(NoticeRules::class)]
#[CoversClass(ReleaseNoteCatalog::class)]
final class NoticeRulesTest extends TestCase
{
    /** @var array{organizer: ?int, contributors: list<int>, roles: list<?int>, services: list<?int>} */
    private const array AFTER = ['organizer' => 1, 'contributors' => [2, 1], 'roles' => [3, null], 'services' => [4]];

    #[Requirement('FR-NTF-005')]
    #[Requirement('FR-BKG-024')]
    public function test_every_kind_of_change_but_a_conflict_writes_notices(): void
    {
        foreach (['created', 'changed', 'cancelled', 'deleted', 'documents', 'approval'] as $change) {
            self::assertTrue(NoticeRules::notifies($change), $change);
        }
        self::assertFalse(NoticeRules::notifies('conflict'));
        self::assertFalse(NoticeRules::notifies(''));
    }

    #[Requirement('FR-NTF-002')]
    public function test_the_organizer_contributors_and_holders_are_addressed_once_each_in_order(): void
    {
        self::assertSame([1, 2, 3, 4], NoticeRules::recipients('changed', self::AFTER, []));
        self::assertSame([2], NoticeRules::recipients('created', ['organizer' => null, 'contributors' => [2], 'roles' => [], 'services' => []], []));
    }

    #[Requirement('FR-NTF-002')]
    #[Requirement('FR-NTF-005')]
    public function test_a_person_the_change_removed_is_told_too(): void
    {
        $changes = [
            'organizer' => [9, 1],
            'contributors' => [[8, 2], [2]],
            'roles' => [[[51, 7, 'Lektorin'], [52, null, '']], [[51, 3, '']]],
            'services' => [[[61, 6, '']], [[61, 4, '']]],
            'title' => ['A', 'B'],
        ];

        self::assertSame([1, 2, 3, 4, 9, 8, 7, 6], NoticeRules::recipients('changed', self::AFTER, $changes));
    }

    #[Requirement('FR-BKG-024')]
    public function test_an_approval_is_addressed_to_the_organizer_alone(): void
    {
        self::assertSame([1], NoticeRules::recipients('approval', self::AFTER, ['organizer' => [9, 1]]));
        self::assertSame([], NoticeRules::recipients('approval', ['organizer' => null, 'contributors' => [2], 'roles' => [], 'services' => []], []));
    }

    #[Requirement('FR-NTF-004')]
    #[Requirement('NFR-PRIV-010')]
    public function test_a_recipient_without_internal_access_reads_no_internal_value_and_no_note(): void
    {
        $changes = [
            'title' => ['A', 'B'],
            'internalRemarks' => ['', 'Schlüssel'],
            'externalPartyContact' => ['', '079 000 00 00'],
            'roles' => [[], [[51, 7, 'Lektorin'], [52, null, 'offen'], 'kein Eintrag']],
            'services' => [[], [[61, 6]]],
        ];

        self::assertSame([
            'title' => 'B',
            'roles' => [[51, 7], [52, null]],
            'services' => [[61, 6]],
        ], NoticeRules::disclosed($changes, false, false));
        self::assertSame([
            'title' => 'B',
            'internalRemarks' => 'Schlüssel',
            'externalPartyContact' => '079 000 00 00',
            'roles' => [[51, 7, 'Lektorin'], [52, null, 'offen']],
            'services' => [[61, 6, null]],
        ], NoticeRules::disclosed($changes, true, false));
        self::assertSame(['roles' => []], NoticeRules::disclosed(['roles' => [[], null]], true, false));
    }

    #[Requirement('NFR-PRIV-010')]
    public function test_a_contact_that_is_internal_only_is_named_to_internal_recipients_only(): void
    {
        $changes = ['organizer' => [1, 2], 'contactInternalOnly' => [false, true], 'title' => ['A', 'B']];

        self::assertSame(['title' => 'B'], NoticeRules::disclosed($changes, false, true));
        self::assertSame(['organizer' => 2, 'contactInternalOnly' => true, 'title' => 'B'], NoticeRules::disclosed($changes, false, false));
        self::assertSame(['organizer' => 2, 'contactInternalOnly' => true, 'title' => 'B'], NoticeRules::disclosed($changes, true, true));
    }

    #[Requirement('NFR-PRIV-010')]
    public function test_a_document_is_named_by_its_file_and_an_internal_one_only_to_internal_recipients(): void
    {
        $external = ['id' => 5, 'file' => 'plan.pdf', 'label' => 'Plan', 'audience' => 'external'];
        $internal = ['id' => 6, 'file' => 'kosten.xlsx', 'label' => 'Kosten', 'audience' => 'internal'];

        self::assertSame(['document' => ['file' => 'plan.pdf', 'removed' => false]], NoticeRules::disclosed(['document' => [null, $external]], false, false));
        self::assertSame(['document' => ['file' => 'plan.pdf', 'removed' => true]], NoticeRules::disclosed(['document' => [$external, null]], false, false));
        self::assertSame([], NoticeRules::disclosed(['document' => [null, $internal]], false, false));
        self::assertSame([], NoticeRules::disclosed(['document' => [$internal, null]], false, false));
        self::assertSame(['document' => ['file' => 'kosten.xlsx', 'removed' => true]], NoticeRules::disclosed(['document' => [$internal, null]], true, false));
        self::assertSame(['document' => ['file' => '', 'removed' => false]], NoticeRules::disclosed(['document' => [null, ['audience' => 'external']]], false, false));
        self::assertSame(['document' => ['file' => '', 'removed' => true]], NoticeRules::disclosed(['document' => ['gone', null]], true, false));
    }

    #[Requirement('FR-USR-015')]
    #[Requirement('FR-NTF-011')]
    public function test_an_address_must_be_a_valid_one_of_at_most_254_characters(): void
    {
        $local = str_repeat('a', 64);
        $longest = $local.'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 58).'.ch';

        self::assertSame(254, strlen($longest));
        self::assertTrue(NoticeRules::email($longest));
        self::assertFalse(NoticeRules::email('a'.$longest));
        self::assertTrue(NoticeRules::email('anna@example.org'));
        self::assertFalse(NoticeRules::email('anna'));
        self::assertFalse(NoticeRules::email(''));
    }

    #[Requirement('FR-NTF-010')]
    #[Requirement('FR-NTF-017')]
    public function test_a_digest_time_is_a_time_of_day_and_an_age_whole_days_up_to_ten_years(): void
    {
        foreach (['00:00', '07:00', '09:59', '19:30', '23:59'] as $time) {
            self::assertTrue(NoticeRules::time($time), $time);
        }
        foreach (['24:00', '7:00', '07:60', ' 07:00', '07:00 ', '07-00', '29:00'] as $time) {
            self::assertFalse(NoticeRules::time($time), $time);
        }
        self::assertTrue(NoticeRules::age(1));
        self::assertTrue(NoticeRules::age(3650));
        self::assertFalse(NoticeRules::age(0));
        self::assertFalse(NoticeRules::age(3651));
    }

    #[Requirement('FR-NTF-026')]
    #[Requirement('FR-NTF-028')]
    public function test_the_release_notes_ship_with_the_code_newest_first(): void
    {
        $days = array_values(ReleaseNoteCatalog::NOTES);
        $sorted = $days;
        rsort($sorted);

        self::assertSame($sorted, $days);
        foreach (array_keys(ReleaseNoteCatalog::NOTES) as $key) {
            self::assertMatchesRegularExpression('/^[a-z_]{1,40}$/', $key);
        }
    }
}
