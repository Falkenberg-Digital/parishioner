<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Communication;

use App\Modules\Communication\Infrastructure\PostHtml;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The markup of content blocks sanitised on the server (FR-PUB-020, NFR-SEC-028, ADR-0099 item 10). */
#[CoversClass(PostHtml::class)]
final class PostHtmlTest extends TestCase
{
    #[Requirement('FR-PUB-020')]
    public function test_a_paragraph_keeps_headings_emphasis_lists_and_links(): void
    {
        $html = '<h2>Fest</h2><p><strong>Alle</strong> sind <em>eingeladen</em>, <a href="https://example.org/fest">mehr</a> und <a href="mailto:info@example.org">Mail</a>.</p><ul><li><p>Eins</p></li></ul><ol><li>Zwei</li></ol><h3>A</h3><h4>B</h4>';

        self::assertSame(
            '<h2>Fest</h2><p><strong>Alle</strong> sind <em>eingeladen</em>, <a href="https://example.org/fest" rel="noopener noreferrer">mehr</a> und <a href="mailto:info&#64;example.org" rel="noopener noreferrer">Mail</a>.</p><ul><li><p>Eins</p></li></ul><ol><li>Zwei</li></ol><h3>A</h3><h4>B</h4>',
            (new PostHtml)->paragraph($html),
        );
    }

    #[Requirement('NFR-SEC-028')]
    public function test_a_paragraph_drops_everything_else_whatever_the_browser_sent(): void
    {
        $html = (new PostHtml)->paragraph('<h1>Gross</h1><p onclick="x()" style="color:red">Text<script>alert(1)</script><img src="https://example.org/a.png"><a href="javascript:alert(1)">Link</a><span>s</span></p><h5>Klein</h5>');

        self::assertSame('Gross<p>Text<a rel="noopener noreferrer">Link</a>s</p>Klein', $html);
    }

    #[Requirement('FR-PUB-020')]
    public function test_an_empty_paragraph_is_stored_as_no_text(): void
    {
        self::assertSame('', (new PostHtml)->paragraph('<p></p><p> </p>'));
        self::assertSame('', (new PostHtml)->paragraph(''));
    }

    #[Requirement('NFR-SEC-028')]
    public function test_raw_html_keeps_safe_markup_and_loses_scripts_handlers_frames_forms_and_styles(): void
    {
        $html = (new PostHtml)->raw('<div class="box"><table><tr><td>1</td></tr></table><img src="https://example.org/a.png" alt="A" onerror="x()"><script>alert(1)</script><iframe src="https://example.org"></iframe><object data="x"></object><form><input name="a"></form><style>p{}</style><p style="color:red"><a href="javascript:alert(1)">x</a><a href="https://example.org">y</a></p></div>');

        self::assertStringContainsString('<table>', $html);
        self::assertStringContainsString('<img src="https://example.org/a.png" alt="A" />', $html);
        self::assertStringContainsString('<a href="https://example.org">y</a>', $html);
        foreach (['<script', 'onerror', '<iframe', '<object', '<form', '<input', '<style', 'style=', 'javascript:', 'alert'] as $gone) {
            self::assertStringNotContainsString($gone, $html);
        }
    }
}
