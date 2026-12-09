<?php

declare(strict_types=1);

namespace Tests\Gates;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use Tooling\Json;
use Tooling\Surface;

/**
 * The interface documents (ADR-0105 item 5): each has its sections, states the support period, and
 * every route of the surface file is described in one of them.
 */
#[CoversNothing]
final class InterfaceDocumentsTest extends TestCase
{
    private const array DOCUMENTS = ['public-web.md', 'calendar-feeds.md', 'exports.md', 'token-pages.md'];

    private const array SECTIONS = ['Purpose', 'Authentication', 'Inputs', 'Outputs', 'Limits', 'Errors', 'Versions'];

    private static function read(string $file): string
    {
        $text = file_get_contents(dirname(__DIR__, 2).'/docs/interfaces/'.$file);
        self::assertIsString($text);

        return $text;
    }

    /** @return iterable<string, array{string}> */
    public static function documents(): iterable
    {
        foreach (self::DOCUMENTS as $document) {
            yield $document => [$document];
        }
    }

    #[DataProvider('documents')]
    #[Requirement('NFR-MNT-010')]
    #[Requirement('INT-WEB-008')]
    public function test_a_document_has_its_sections_in_order_and_states_the_support_period(string $document): void
    {
        $text = self::read($document);
        preg_match_all('/^## (.+)$/m', $text, $headings);

        self::assertSame(self::SECTIONS, $headings[1]);
        $versions = (string) preg_replace('/\s+/', ' ', substr($text, (int) strpos($text, '## Versions')));
        self::assertStringContainsString('twelve months after its successor is published', $versions);
        self::assertStringContainsString('surface.json', $text);
    }

    #[Requirement('NFR-MNT-010')]
    public function test_every_listed_route_is_described_by_its_path(): void
    {
        $text = implode("\n", array_map(self::read(...), self::DOCUMENTS));
        foreach (Json::list(Json::read(dirname(__DIR__, 2).'/'.Surface::FILE), 'routes') as $route) {
            $uri = Json::string($route, 'uri');
            $described = str_contains($text, $uri) || str_contains($text, (string) preg_replace('#^public/v1/#', '', $uri));
            if (! $described && preg_match('#^public/v1/posts/\{post\}/images/\{file\}/\d+$#', $uri) === 1) {
                $described = str_contains($text, 'posts/{post}/images/{file}/{480,960,1600}');
            }
            self::assertTrue($described, $uri.' is not described in docs/interfaces/.');
        }
    }
}
