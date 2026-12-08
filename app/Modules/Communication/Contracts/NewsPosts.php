<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * The news posts of the tenant (FR-PUB-001 to FR-PUB-018, FR-PUB-028 to FR-PUB-033, FR-ADM-027,
 * ADR-0099). The caller checks the permissions; every change is audited with the account.
 */
interface NewsPosts
{
    public const int TITLE_LENGTH = 200;

    public const int LEAD_LENGTH = 1000;

    public const int AUTHOR_LENGTH = 100;

    public const int CREDIT_LENGTH = 200;

    public const int MIN_SLOTS = 1;

    public const int MAX_SLOTS = 24;

    public const int DEFAULT_SLOTS = 6;

    /** @return list<NewsPost> every post, newest start first */
    public function all(): array;

    public function find(int $post): ?NewsPost;

    /** Saves a new draft; its id, or why not. */
    public function add(PostDraft $draft, int $account): int|PostProblem;

    /** Saves the post's new values; null when saved. */
    public function change(int $post, PostDraft $draft, int $account): ?PostProblem;

    /** Sets the status to draft or finished (FR-PUB-008, FR-PUB-014); a post whose period has ended cannot be finished. */
    public function setStatus(int $post, PostStatus $status, int $account): ?PostProblem;

    /** A new draft with the post's values and a copy of its image (FR-PUB-017); its id, or null when the post does not exist. */
    public function duplicate(int $post, int $account): ?int;

    /** Removes the post and its files (FR-PUB-004 criterion 3). */
    public function remove(int $post, int $account): bool;

    /** The stored image of the post. */
    public function image(int $post): ?PostFile;

    /** Archives every finished post whose period has ended (FR-PUB-013); the number archived. */
    public function archiveEnded(): int;

    /** The home page as public output will show it now (FR-PUB-033). */
    public function home(): HomePage;

    /** The number of home-page slots (FR-PUB-029). */
    public function slotCount(): int;

    /**
     * Sets the number of home-page slots (FR-ADM-027); the posts whose fixed position it would leave
     * without a slot, in which case nothing changed, or [] when it was set.
     *
     * @return list<NewsPost>
     */
    public function setSlotCount(int $count): array;
}
