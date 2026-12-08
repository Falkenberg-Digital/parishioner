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

    /** Characters of a paragraph's rich text, as the editor sends it. */
    public const int PARAGRAPH_LENGTH = 20_000;

    /** Characters of a raw HTML block. */
    public const int RAW_HTML_LENGTH = 50_000;

    public const int LABEL_LENGTH = 200;

    public const int REFERENCE_LENGTH = 300;

    public const int GALLERY_IMAGES = 50;

    public const int BLOCKS = 100;

    /** The widths in pixels an image is delivered in by public output, never wider than stored (ADR-0100 item 6). */
    public const array IMAGE_WIDTHS = [480, 960, 1600];

    public const int MIN_SLOTS = 1;

    public const int MAX_SLOTS = 24;

    public const int DEFAULT_SLOTS = 6;

    /** @return list<NewsPost> every post, newest start first */
    public function all(): array;

    public function find(int $post): ?NewsPost;

    /** Saves a new draft; its id, or why not. */
    public function add(PostDraft $draft, int $account): int|PostProblem|BlockRefusal;

    /**
     * Saves a new event post of the booking as a draft (FR-PUB-034, FR-PUB-042); its id, or why not.
     * The draft carries the timing; an empty title or lead stands for the booking's. The caller
     * checks that the account may edit the booking and manage news (FR-PUB-041).
     */
    public function addEventPost(int $booking, PostDraft $draft, int $account): int|PostProblem|BlockRefusal;

    /** The event post of the booking, if it has one (FR-PUB-042). */
    public function eventPostOf(int $booking): ?int;

    /**
     * The title and lead that stand in for an empty title or lead of the booking's event post
     * (FR-PUB-035); null when the booking is gone.
     *
     * @return array{title: string, lead: string}|null
     */
    public function eventStandIns(int $booking): ?array;

    /** Saves the post's new values and blocks; null when saved. */
    public function change(int $post, PostDraft $draft, int $account): PostProblem|BlockRefusal|null;

    /** Sets the status to draft or finished (FR-PUB-008, FR-PUB-014); a post whose period has ended cannot be finished. */
    public function setStatus(int $post, PostStatus $status, int $account): ?PostProblem;

    /** A new draft with the post's values, a copy of its image and its blocks with copies of their files (FR-PUB-017); its id, or null when the post does not exist. */
    public function duplicate(int $post, int $account): ?int;

    /** Removes the post and its files (FR-PUB-004 criterion 3). */
    public function remove(int $post, int $account): bool;

    /** The stored image of the post. */
    public function image(int $post): ?PostFile;

    /** A file of one of the post's blocks (FR-PUB-021, FR-PUB-022, FR-PUB-025); null when the post holds no such file. */
    public function file(int $post, int $file): ?PostFile;

    /**
     * The post's image or an image of one of its blocks, scaled to one of the declared widths and
     * kept; the stored image itself when it is not wider (ADR-0100 item 6).
     */
    public function scaled(int $post, int $file, int $width): ?PostFile;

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
