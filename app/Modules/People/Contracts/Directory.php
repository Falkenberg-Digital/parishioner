<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The directory of the current tenant (FR-DIR-001 to FR-DIR-036, ADR-0092): its views, the person
 * card, and the changes an account with the directory permission makes. Every read takes the
 * account that reads, because the contact details and the history are given only to who may read
 * them; every change takes the account that makes it, which the record names (FR-DIR-024).
 */
interface Directory
{
    /** At most this many rows on a page (NFR-PERF-012). */
    public const int MAX_PAGE_SIZE = 200;

    /** At most this many e-mail addresses on one person. */
    public const int MAX_EMAILS = 10;

    /** The longest given or family name, abbreviation, function or published profession, and phone number. */
    public const int NAME_LENGTH = 100;

    public const int ABBREVIATION_LENGTH = 10;

    public const int TEXT_LENGTH = 100;

    public const int PHONE_LENGTH = 40;

    /** One page of a view, as the reading account may see it. */
    public function page(DirectoryQuery $query, int $viewer): DirectoryPage;

    /** One person as the reading account may see them, or null when there is no such person. */
    public function details(int $person, int $viewer): ?PersonDetails;

    /** Whether the account holds the directory permission (FR-DIR-023, FR-DIR-035). */
    public function mayMaintain(int $account): bool;

    /**
     * Whether the account may read the contact details of the person: with the contact-data
     * permission for the whole tenant or for a parish of one of the person's groups, or as the
     * person's own account (FR-DIR-029, FR-DIR-030, NFR-PRIV-004).
     */
    public function mayReadContact(int $viewer, int $person): bool;

    /** Creates a person with the next display number (FR-DIR-006, FR-DIR-023). */
    public function create(PersonDraft $draft, int $actor): int|PersonRefusal;

    /**
     * Changes every attribute of a person but the display number (FR-DIR-024).
     *
     * @throws \InvalidArgumentException when there is no such person
     */
    public function change(int $person, PersonDraft $draft, int $actor): ?PersonRefusal;

    /**
     * Changes the contact details of a person and nothing else: the route of a person's own account
     * (FR-DIR-025).
     *
     * @throws \InvalidArgumentException when there is no such person
     */
    public function changeContact(int $person, ContactDetails $contact, int $actor): ?PersonRefusal;

    /**
     * Archives or restores a person; nothing else changes (FR-DIR-005, FR-DIR-027, FR-DIR-028).
     *
     * @throws \InvalidArgumentException when there is no such person
     */
    public function setArchived(int $person, bool $archived, int $actor): void;

    /**
     * The persons a draft resembles (FR-DIR-026): the same normalised family name and initial of the
     * given name, or one of the same e-mail addresses. A save is never refused for it.
     *
     * @return list<DuplicateCandidate>
     */
    public function duplicates(PersonDraft $draft, ?int $except = null): array;

    /**
     * The persons a public channel may show, with what it may show of them (FR-DIR-031): only who
     * is not archived and has the flag of the channel set.
     *
     * @return list<PublicPerson>
     */
    public function published(PublicChannel $channel): array;

    /**
     * The e-mail addresses of the direct members of a group that the account may read, the first of
     * each member (FR-DIR-014).
     *
     * @return list<string>
     */
    public function groupAddresses(int $group, int $viewer): array;
}
