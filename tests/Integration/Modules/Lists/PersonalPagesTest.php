<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Lists;

use App\Modules\Lists\Application\PersonalPageKeeping;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\PersonalPageAddress;
use App\Modules\Lists\Contracts\PersonalPages;
use App\Modules\People\Contracts\People;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Who looks after the address of a personal page, and what an address opens (ADR-0084). */
#[CoversClass(PersonalPageKeeping::class)]
final class PersonalPagesTest extends TestCase
{
    use TenantDatabases;

    private PersonalPages $pages;

    private ListReader $anna;

    private ListReader $ada;

    private int $vera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-01-31 23:30:00 UTC')));
        $this->pages = $this->app->make(PersonalPages::class);
        $anna = AccountFactory::new()->create();
        $ada = AccountFactory::new()->create();
        $this->anna = new ListReader($anna->id, $anna->person_id, false);
        $this->ada = new ListReader($ada->id, $ada->person_id, true);
        $this->vera = $this->app->make(People::class)->register('Vera', 'Frei', null);
    }

    #[Requirement('FR-LST-078')]
    #[Requirement('FR-USR-026')]
    public function test_only_the_person_and_an_administrator_look_after_an_address(): void
    {
        // A user issues and revokes for themselves only; nobody issues for a person who does not exist.
        self::assertNull($this->pages->issue($this->anna, $this->vera));
        self::assertNull($this->pages->issue($this->anna, $this->ada->person));
        self::assertNull($this->pages->issue($this->ada, 999_999));
        self::assertNull($this->pages->address($this->vera));
        self::assertSame([], $this->pages->addresses());

        $own = $this->pages->issue($this->anna, $this->anna->person);
        $veras = $this->pages->issue($this->ada, $this->vera);
        self::assertNotNull($own);
        self::assertNotNull($veras);
        self::assertNull($this->pages->revoke($this->anna, $this->vera));
        self::assertSame($this->vera, $this->pages->open($veras->value)?->person);

        $address = $this->pages->address($this->vera);
        self::assertEquals(new PersonalPageAddress($this->vera, $this->ada->account, $address?->issuedAt ?? 0, $veras->expiresAt, $address?->lastUsedAt, true), $address);
        self::assertSame([$this->vera, $this->anna->person], array_map(static fn (PersonalPageAddress $address): int => $address->person, $this->pages->addresses()));

        // An administrator revokes anybody's; revoking again ends nothing.
        self::assertSame(1, $this->pages->revoke($this->ada, $this->anna->person));
        self::assertSame(0, $this->pages->revoke($this->ada, $this->anna->person));
        self::assertNull($this->pages->open($own->value));
        self::assertSame(1, $this->pages->revoke($this->ada, $this->vera));
        self::assertNull($this->pages->open($veras->value));
    }

    #[Requirement('FR-LST-077')]
    public function test_the_period_is_the_current_month_of_the_tenant_and_the_three_after_it(): void
    {
        // It is 00:30 on 1 February in Zurich while the UTC day is still 31 January.
        $issued = $this->pages->issue($this->ada, $this->vera);
        self::assertNotNull($issued);

        $page = $this->pages->open($issued->value);
        self::assertSame(['2027-02-01', '2027-05-31'], [$page?->from, $page?->until]);
        self::assertSame([], $page?->assignments);
        self::assertFalse($page?->more);
        self::assertSame($issued->expiresAt, $page?->expiresAt);
        self::assertNull($this->pages->open('pt_'.str_repeat('a', 43)));
        self::assertNull($this->pages->open(''));
    }
}
