<?php

declare(strict_types=1);

namespace Tooling;

use RuntimeException;

/**
 * Translation catalogues (ADR-0010, ADR-0012, ADR-0013, NFR-I18N-017) and gates U7 to U9.
 *
 * Layout under lang/: `<locale>.json` (flat keys) plus Laravel group files `<locale>/<group>.php`;
 * `en.meta.json` holds the English context note of every key; `review/<locale>.json` holds the
 * review state of every non-English entry; `terminology/<locale>.json` the fixed translation of
 * every glossary term the interface uses. `de_CH` and the pseudo-locale are generated.
 */
final class Translations
{
    public const string SOURCE = 'en';

    /** @var array{shipped: list<string>, pseudo: string, regional: array<string, string>} */
    public readonly array $config;

    public function __construct(private readonly string $root)
    {
        /** @var array{shipped: list<string>, pseudo: string, regional: array<string, string>} $config */
        $config = require $root.'/config/locales.php';
        $this->config = $config;
    }

    /** @return array<string, string> flat key => text */
    public function catalogue(string $locale): array
    {
        $messages = [];
        $json = $this->root."/lang/{$locale}.json";
        if (is_file($json)) {
            foreach (Json::read($json) as $key => $text) {
                $messages[$key] = is_string($text) ? $text : throw new RuntimeException("lang/{$locale}.json: {$key} is not a string.");
            }
        }
        foreach (Files::glob($this->root."/lang/{$locale}/*.php") as $file) {
            $group = basename($file, '.php');
            $data = require $file;
            foreach (self::flatten(is_array($data) ? $data : [], $group) as $groupKey => $groupText) {
                $messages[$groupKey] = $groupText;
            }
        }
        ksort($messages);

        return $messages;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<string, string>
     */
    public static function flatten(array $data, string $prefix): array
    {
        $flat = [];
        foreach ($data as $key => $value) {
            $path = $prefix.'.'.$key;
            if (is_array($value)) {
                $flat += self::flatten($value, $path);
            } elseif (is_string($value)) {
                $flat[$path] = $value;
            }
        }

        return $flat;
    }

    /** @return list<string> */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:([a-zA-Z_][a-zA-Z0-9_]*)/', $text, $m);
        $names = array_values(array_unique(array_map('strtolower', $m[1])));
        sort($names);

        return $names;
    }

    public static function pluralForms(string $text): int
    {
        $forms = preg_split('/(?<!\\\\)\|/', $text);

        return $forms === false ? 1 : count($forms);
    }

    private static function timestamp(string $date): int
    {
        $time = strtotime($date);

        return $time === false ? throw new RuntimeException("Not a date: {$date}") : $time;
    }

    public static function sourceHash(string $text): string
    {
        return substr(hash('sha256', $text), 0, 16);
    }

    /** U8: completeness, placeholders and plural forms of every shipped locale. */
    public function completeness(): Result
    {
        $result = new Result('U8 catalogues complete in every shipped locale');
        $source = $this->catalogue(self::SOURCE);
        $result->metric('keys', count($source));
        $meta = Json::read($this->root.'/lang/en.meta.json');
        foreach ($source as $key => $text) {
            $note = $meta[$key] ?? null;
            if (! is_string($note) || trim($note) === '') {
                $result->fail("en.meta.json has no context note for {$key}.");
            }
        }
        foreach (array_keys($meta) as $key) {
            if (! isset($source[$key])) {
                $result->fail("en.meta.json has a note for unknown key {$key}.");
            }
        }

        foreach ($this->config['shipped'] as $locale) {
            if ($locale === self::SOURCE) {
                continue;
            }
            $target = $this->catalogue($locale);
            foreach ($source as $key => $text) {
                if (! isset($target[$key])) {
                    $result->fail("{$locale}: missing {$key}.");

                    continue;
                }
                if (self::placeholders($text) !== self::placeholders($target[$key])) {
                    $result->fail("{$locale}: {$key} has placeholders [".implode(', ', self::placeholders($target[$key])).'], English has ['.implode(', ', self::placeholders($text)).'].');
                }
                if (self::pluralForms($text) !== self::pluralForms($target[$key])) {
                    $result->fail("{$locale}: {$key} has ".self::pluralForms($target[$key]).' plural forms, English has '.self::pluralForms($text).'.');
                }
            }
            foreach (array_keys(array_diff_key($target, $source)) as $extra) {
                $result->fail("{$locale}: {$extra} does not exist in English.");
            }
        }

        return $result;
    }

    /**
     * U9: review state and terminology. With $releaseDate, also the age of unreviewed entries.
     *
     * @param  list<string>  $glossaryTerms  terms of the catalog's glossary
     */
    public function review(array $glossaryTerms, ?string $releaseDate = null, int $maxDays = 30): Result
    {
        $result = new Result('U9 review state and terminology');
        $source = $this->catalogue(self::SOURCE);
        $glossary = self::interfaceTerms($glossaryTerms, array_values($source));
        $result->metric('glossary terms in the interface', count($glossary));

        foreach ($this->config['shipped'] as $locale) {
            if ($locale === self::SOURCE) {
                continue;
            }
            $reviewFile = $this->root."/lang/review/{$locale}.json";
            $review = is_file($reviewFile) ? Json::read($reviewFile) : [];
            $machine = 0;
            foreach ($source as $key => $text) {
                $entry = $review[$key] ?? null;
                if (! is_array($entry)) {
                    $result->fail("review/{$locale}.json has no entry for {$key}.");

                    continue;
                }
                $state = Json::nullableString($entry, 'state');
                if (! in_array($state, ['machine', 'reviewed'], true) || Json::nullableString($entry, 'by') === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', Json::nullableString($entry, 'date') ?? '') !== 1) {
                    $result->fail("review/{$locale}.json: {$key} needs state (machine|reviewed), by and date.");

                    continue;
                }
                $current = Json::nullableString($entry, 'source') === self::sourceHash($text);
                if ($state === 'reviewed' && ! $current) {
                    $result->fail("review/{$locale}.json: {$key} is marked reviewed, but the English text changed since.");
                }
                if ($state === 'machine' || ! $current) {
                    $machine++;
                    $days = $releaseDate === null ? 0 : (int) ((self::timestamp($releaseDate) - self::timestamp(Json::string($entry, 'date'))) / 86400);
                    if ($days > $maxDays) {
                        $result->fail("{$locale}: {$key} has been unreviewed for {$days} days.");
                    }
                }
            }
            foreach (array_keys(array_diff_key($review, $source)) as $extra) {
                $result->fail("review/{$locale}.json has an entry for unknown key {$extra}.");
            }
            $result->metric("unreviewed {$locale}", $machine);

            $termFile = $this->root."/lang/terminology/{$locale}.json";
            $terms = is_file($termFile) ? Json::read($termFile) : [];
            foreach ($glossary as $term) {
                if (! is_string($terms[$term] ?? null) || $terms[$term] === '') {
                    $result->fail("terminology/{$locale}.json has no fixed translation for the glossary term '{$term}'.");
                }
            }
        }

        return $result;
    }

    /**
     * Glossary terms that occur in the English interface text, as whole words.
     *
     * @param  list<string>  $glossary
     * @param  list<string>  $texts
     * @return list<string>
     */
    public static function interfaceTerms(array $glossary, array $texts): array
    {
        $all = implode("\n", $texts);
        $used = array_filter($glossary, static fn (string $term): bool => preg_match('/\b'.preg_quote($term, '/').'s?\b/i', $all) === 1);

        return array_values($used);
    }

    /** @return array<string, array<string, string>> generated file => content */
    public function generated(): array
    {
        $files = [];
        foreach ($this->config['regional'] as $regional => $base) {
            $messages = array_map(static fn (string $t): string => str_replace(['ß', 'ẞ'], ['ss', 'SS'], $t), $this->catalogue($base));
            $files["lang/{$regional}.json"] = $messages;
        }
        $files['lang/'.$this->config['pseudo'].'.json'] = array_map(self::pseudo(...), $this->catalogue(self::SOURCE));

        return $files;
    }

    /** Lengthens a string by 40 % and wraps it in markers, keeping placeholders and plural bars. */
    public static function pseudo(string $text): string
    {
        $map = ['a' => 'á', 'e' => 'é', 'i' => 'í', 'o' => 'ó', 'u' => 'ú', 'A' => 'Á', 'E' => 'É', 'I' => 'Í', 'O' => 'Ó', 'U' => 'Ú', 'c' => 'ç', 'n' => 'ñ', 'y' => 'ý'];
        $parts = preg_split('/(:[a-zA-Z_][a-zA-Z0-9_]*|\{\d+\}|\[\d+,\*?\d*\]|\|)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            $parts = [$text];
        }
        $out = '';
        foreach ($parts as $part) {
            $out .= preg_match('/^(:[a-zA-Z_]|\{\d|\[\d|\|)/', $part) === 1 ? $part : strtr($part, $map);
        }
        $pad = (int) ceil(mb_strlen($text) * 0.4);

        return implode('|', array_map(static fn (string $segment): string => '⟦'.$segment.str_repeat('~', max(1, (int) ceil($pad / max(1, substr_count($out, '|') + 1)))).'⟧', explode('|', $out)));
    }

    /**
     * U7: no literal text in Svelte templates, and every key the code uses exists in English.
     *
     * @param  list<string>  $svelteFiles
     * @param  list<string>  $codeFiles  .ts, .svelte and .php files that call t() or __()
     */
    public function literals(array $svelteFiles, array $codeFiles): Result
    {
        $result = new Result('U7 no literal interface text; every used key exists');
        foreach ($svelteFiles as $file) {
            foreach (self::literalTexts(Files::read($this->root, $file)) as [$line, $text]) {
                $result->fail("{$file}:{$line}: literal text \"{$text}\"; use t('…').");
            }
        }

        $source = $this->catalogue(self::SOURCE);
        $used = 0;
        foreach ($codeFiles as $file) {
            preg_match_all("/(?<![\\w$])(?:t|__|trans_choice|tc)\\(\\s*'([a-z0-9_]+(?:\\.[a-zA-Z0-9_]+)+)'/", Files::read($this->root, $file), $m);
            foreach ($m[1] as $key) {
                $used++;
                if (! isset($source[$key])) {
                    $result->fail("{$file}: key {$key} does not exist in the English catalogue.");
                }
            }
        }

        return $result->metric('Svelte files', count($svelteFiles))->metric('key uses', $used);
    }

    /**
     * Text nodes and user-visible attributes with letters in a Svelte file's markup.
     *
     * @return list<array{int, string}>
     */
    public static function literalTexts(string $svelte): array
    {
        // Blank out script, style and comments, keeping line numbers.
        $blank = static fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', is_string($m[0] ?? null) ? $m[0] : '');
        $markup = (string) preg_replace_callback('#<script\b[^>]*>.*?</script>|<style\b[^>]*>.*?</style>|<!--.*?-->#s', $blank, $svelte);
        // Blank out {…} expressions, including nested braces.
        $out = '';
        $depth = 0;
        $quote = null;
        $length = strlen($markup);
        for ($i = 0; $i < $length; $i++) {
            $c = $markup[$i];
            if ($depth > 0) {
                if ($quote !== null) {
                    if ($c === $quote && $markup[$i - 1] !== '\\') {
                        $quote = null;
                    }
                } elseif ($c === '"' || $c === "'" || $c === '`') {
                    $quote = $c;
                } elseif ($c === '{') {
                    $depth++;
                } elseif ($c === '}') {
                    $depth--;
                }
                $out .= $c === "\n" ? "\n" : ' ';

                continue;
            }
            if ($c === '{') {
                $depth = 1;
                $out .= ' ';

                continue;
            }
            $out .= $c;
        }

        $found = [];
        foreach (explode("\n", $out) as $n => $line) {
            if (preg_match_all('/\b(?:placeholder|title|alt|aria-label|label)="([^"]*[A-Za-z][^"]*)"/', $line, $attrs) > 0) {
                foreach ($attrs[1] as $value) {
                    $found[] = [$n + 1, $value];
                }
            }
        }

        // Remove tags (with their attributes), then look for remaining text with a letter.
        $text = (string) preg_replace_callback('/<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', $blank, $out);
        foreach (explode("\n", $text) as $n => $line) {
            if (preg_match('/\p{L}{2,}/u', $line) === 1) {
                $found[] = [$n + 1, trim($line)];
            }
        }

        return $found;
    }
}
