<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use DateTimeImmutable;

/**
 * One booking on a personal page (FR-LST-077, ADR-0084 item 7): its title, its time, its rooms and
 * the part the person has in it. Rooms, roles and services are named by their identifiers; nothing
 * else of the booking is carried.
 */
final readonly class PersonalAssignment
{
    /**
     * @param  list<int>  $rooms
     * @param  list<int>  $roles  the roles the person holds
     * @param  list<int>  $services  the services the person answers for
     */
    public function __construct(
        public string $title,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public array $rooms,
        public bool $organizer,
        public bool $contributor,
        public array $roles,
        public array $services,
    ) {}
}
