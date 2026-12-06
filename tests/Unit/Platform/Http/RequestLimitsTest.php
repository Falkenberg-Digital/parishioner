<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Http;

use App\Platform\Http\LimitRequests;
use App\Platform\Http\RefuseCredentialsInAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The pure rules behind the request middlewares (ADR-0042 items 2 and 6). */
#[CoversClass(RefuseCredentialsInAddress::class)]
#[CoversClass(LimitRequests::class)]
final class RequestLimitsTest extends TestCase
{
    #[Requirement('NFR-SEC-001')]
    public function test_secret_fields_are_named_in_the_query_and_sorted(): void
    {
        self::assertSame(
            ['code', 'password', 'token'],
            RefuseCredentialsInAddress::offending(['token', 'page', 'PASSWORD', 'code', 'password'], [], 'parishioner_session'),
        );
        self::assertSame([], RefuseCredentialsInAddress::offending(['page', 'q', 0], ['password', 'code', '_token'], 'parishioner_session'));
    }

    #[Requirement('NFR-SEC-002')]
    public function test_the_session_name_is_refused_in_the_query_and_the_body(): void
    {
        self::assertSame(['parishioner_session'], RefuseCredentialsInAddress::offending(['Parishioner_Session'], [], 'parishioner_session'));
        self::assertSame(['parishioner_session'], RefuseCredentialsInAddress::offending(['parishioner_session'], [], 'Parishioner_Session'));
        self::assertSame(['parishioner_session'], RefuseCredentialsInAddress::offending([], ['parishioner_session'], 'Parishioner_Session'));
        self::assertSame(['parishioner_session'], RefuseCredentialsInAddress::offending([], ['Parishioner_Session'], 'parishioner_session'));
        self::assertSame(['parishioner_session'], RefuseCredentialsInAddress::offending(['parishioner_session'], ['parishioner_session'], 'Parishioner_Session'));
        self::assertSame(['_token', 'parishioner_session'], RefuseCredentialsInAddress::offending(['_token'], ['parishioner_session'], 'parishioner_session'));
    }

    #[Requirement('NFR-SEC-036')]
    public function test_a_body_is_too_large_only_above_one_megabyte(): void
    {
        self::assertSame(1_048_576, LimitRequests::BODY_BYTES);
        self::assertFalse(LimitRequests::tooLarge(LimitRequests::BODY_BYTES));
        self::assertTrue(LimitRequests::tooLarge(LimitRequests::BODY_BYTES + 1));
        self::assertTrue(LimitRequests::tooLarge(LimitRequests::BODY_BYTES + 1, false));
    }

    #[Requirement('NFR-SEC-030')]
    public function test_an_upload_route_takes_twenty_one_megabytes(): void
    {
        self::assertSame(22_020_096, LimitRequests::UPLOAD_BYTES);
        self::assertFalse(LimitRequests::tooLarge(LimitRequests::UPLOAD_BYTES, true));
        self::assertTrue(LimitRequests::tooLarge(LimitRequests::UPLOAD_BYTES + 1, true));
    }
}
