<?php

declare(strict_types=1);

namespace App\Modules\Communication\Infrastructure;

use App\Modules\Communication\Contracts\NewsPosts;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanitises the markup of content blocks on the server, whatever the browser sent (FR-PUB-020,
 * NFR-SEC-028, ADR-0099 item 10). A paragraph keeps exactly the headings of levels 2 to 4, bold,
 * italic, lists, line breaks and links to `https`, `http` or `mailto`; of other
 * formatting only the text stays. A raw HTML block keeps the safe
 * elements of the W3C sanitizer reference without scripts, event handlers, frames, objects, forms
 * or styles, and links and media only to those schemes.
 */
final class PostHtml
{
    private const array PARAGRAPH = ['p', 'h2', 'h3', 'h4', 'strong', 'em', 'ul', 'ol', 'li', 'br'];

    /** Elements a pasted text often carries: their text stays, the element goes. */
    private const array UNWRAPPED = ['h1', 'h5', 'h6', 'span', 'div', 'b', 'i', 'u', 's', 'sub', 'sup', 'font', 'blockquote', 'code', 'pre', 'section', 'article', 'small', 'mark'];

    private const array DROPPED = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'select', 'option', 'textarea', 'link', 'meta', 'base', 'template', 'noscript', 'svg', 'math'];

    private ?HtmlSanitizer $paragraph = null;

    private ?HtmlSanitizer $raw = null;

    public function paragraph(string $html): string
    {
        $this->paragraph ??= new HtmlSanitizer(array_reduce(
            self::PARAGRAPH,
            static fn (HtmlSanitizerConfig $config, string $element): HtmlSanitizerConfig => $config->allowElement($element),
            array_reduce(self::UNWRAPPED, static fn (HtmlSanitizerConfig $config, string $element): HtmlSanitizerConfig => $config->blockElement($element), new HtmlSanitizerConfig)
                ->allowElement('a', ['href'])
                ->allowLinkSchemes(['https', 'http', 'mailto'])
                ->forceAttribute('a', 'rel', 'noopener noreferrer')
                ->withMaxInputLength(NewsPosts::PARAGRAPH_LENGTH),
        ));

        return self::empty($this->paragraph->sanitize($html));
    }

    public function raw(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowMediaSchemes(['https'])
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->dropAttribute('style', '*')
            ->withMaxInputLength(NewsPosts::RAW_HTML_LENGTH);
        foreach (self::DROPPED as $element) {
            $config = $config->dropElement($element);
        }
        $this->raw ??= new HtmlSanitizer($config);

        return trim($this->raw->sanitize($html));
    }

    /** An editor's empty paragraph is stored as no text. */
    private static function empty(string $html): string
    {
        return trim(strip_tags($html)) === '' ? '' : trim($html);
    }
}
