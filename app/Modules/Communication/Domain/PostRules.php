<?php

declare(strict_types=1);

namespace App\Modules\Communication\Domain;

/**
 * The checks of a post's own values before it is saved (FR-PUB-001, FR-PUB-002, FR-PUB-005,
 * FR-PUB-028, ADR-0099 items 1, 2, 7 and 8). A problem is named by its code; the store checks the
 * areas against the catalog.
 */
final class PostRules
{
    public const int TITLE_LENGTH = 200;

    public const int LEAD_LENGTH = 1000;

    public const int AUTHOR_LENGTH = 100;

    public const int CREDIT_LENGTH = 200;

    /**
     * The cleaned values, or the code of the first problem.
     *
     * @param  bool  $hasImage  whether the post will carry an image (a new one, or the stored one kept)
     * @param  bool  $ordered  whether the end lies after the start
     * @param  bool  $fallback  whether an empty title and lead stand for those of a booking (an event post, FR-PUB-035)
     * @return array{title: string, lead: string, author: ?string, credit: ?string}|string
     */
    public static function clean(string $title, string $lead, ?string $author, ?string $credit, bool $hasImage, bool $ordered, ?int $position, int $slots, bool $fallback = false): array|string
    {
        $title = self::line($title);
        $lead = self::text($lead);
        $author = self::line($author ?? '');
        $credit = self::line($credit ?? '');

        return match (true) {
            $title === '' && ! $fallback => 'title_missing',
            mb_strlen($title) > self::TITLE_LENGTH => 'title_too_long',
            $lead === '' && ! $fallback => 'lead_missing',
            mb_strlen($lead) > self::LEAD_LENGTH => 'lead_too_long',
            mb_strlen($author) > self::AUTHOR_LENGTH => 'author_too_long',
            $hasImage && $credit === '' => 'credit_missing',
            mb_strlen($credit) > self::CREDIT_LENGTH => 'credit_too_long',
            ! $ordered => 'end_before_start',
            $position !== null && ($position < 1 || $position > $slots) => 'position_above_slots',
            default => ['title' => $title, 'lead' => $lead, 'author' => $author === '' ? null : $author, 'credit' => $hasImage ? $credit : null],
        };
    }

    /** One line: runs of white space as one space, trimmed. */
    private static function line(string $given): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $given));
    }

    /** Several lines: line breaks as `\n`, trimmed at both ends. */
    private static function text(string $given): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $given));
    }
}
