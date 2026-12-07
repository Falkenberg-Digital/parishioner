<?php

declare(strict_types=1);

namespace Tooling;

/** The file-scanning gates of pipeline stage 1. Each method checks one rule of the guardrails. */
final class StaticGates
{
    public function __construct(private readonly string $root) {}

    /** L1: image tags are exact, never `latest`, and agree between compose, Dockerfiles and guardrails.json. */
    public function images(): Result
    {
        $result = new Result('L1 pinned images');
        $expected = Json::map(Json::read($this->root.'/guardrails.json'), 'images');
        $sources = ['compose.yaml' => '/^\s*image:\s*(\S+)/m'];
        foreach (Files::find($this->root, ['docker'], '/^Dockerfile/') as $dockerfile) {
            $sources[$dockerfile] = '/^FROM\s+(\S+)/m';
        }

        $seen = [];
        foreach ($sources as $file => $pattern) {
            preg_match_all($pattern, Files::read($this->root, $file), $matches);
            foreach ($matches[1] as $image) {
                if (str_starts_with($image, 'parishioner/')) {
                    continue;
                }
                $seen[] = $image;
                if (! in_array($image, $expected, true)) {
                    $result->fail("{$file} uses {$image}, which guardrails.json does not list.");
                }
                if (preg_match('/:(latest|[0-9]+|[0-9]+\.[0-9]+)(-[a-z]+)?$/', $image) === 1 || ! str_contains($image, ':')) {
                    $result->fail("{$file}: {$image} is not pinned to an exact version.");
                }
            }
        }
        foreach ($expected as $name => $image) {
            if (! in_array($image, $seen, true)) {
                $result->fail("guardrails.json lists {$name} = ".(is_string($image) ? $image : '?').', which no Compose or Dockerfile uses.');
            }
        }

        return $result->metric('images', count(array_unique($seen)));
    }

    /** NFR-MNT-008: every dependency is declared with an exact version. */
    public function pins(): Result
    {
        $result = new Result('NFR-MNT-008 exact dependency versions');
        $composer = Json::read($this->root.'/composer.json');
        $count = 0;
        foreach (['require', 'require-dev'] as $section) {
            foreach (Json::map($composer, $section) as $name => $constraint) {
                if ($name === 'php' || str_starts_with($name, 'ext-')) {
                    continue;
                }
                $count++;
                if (! is_string($constraint) || preg_match('/^v?\d+\.\d+\.\d+([-.][0-9A-Za-z.]+)?$/', $constraint) !== 1) {
                    $result->fail("composer.json {$section}.{$name} is '".(is_string($constraint) ? $constraint : '?')."', not an exact version.");
                }
            }
        }

        $package = Json::read($this->root.'/package.json');
        foreach (['dependencies', 'devDependencies', 'optionalDependencies', 'overrides'] as $section) {
            foreach (Json::map($package, $section) as $name => $constraint) {
                $count++;
                $version = is_string($constraint) ? (string) preg_replace('/^npm:@?[^@]+@/', '', $constraint) : '';
                if (preg_match('/^\d+\.\d+\.\d+([-.][0-9A-Za-z.]+)?$/', $version) !== 1) {
                    $result->fail("package.json {$section}.{$name} is '".(is_string($constraint) ? $constraint : '?')."', not an exact version.");
                }
            }
        }
        foreach (['composer.lock', 'package-lock.json'] as $lock) {
            if (! is_file($this->root.'/'.$lock)) {
                $result->fail("{$lock} is missing.");
            }
        }

        return $result->metric('declared dependencies', $count);
    }

    /**
     * D6 (ADR-0075): no locked dependency is deprecated (npm) or abandoned (Composer) unless
     * deprecations.json accepts it with a reason and a decision. An accepted entry that no longer
     * matches fails, so the list only shrinks.
     */
    public function deprecations(): Result
    {
        $result = new Result('D6 deprecated and abandoned dependencies');
        $found = [];
        foreach (Json::map(Json::read($this->root.'/package-lock.json'), 'packages') as $path => $entry) {
            $entry = is_array($entry) ? $entry : [];
            $notice = Json::nullableString($entry, 'deprecated');
            if ($notice !== null && $path !== '') {
                $name = Json::nullableString($entry, 'name') ?? (string) preg_replace('~^.*node_modules/~', '', $path);
                $found["npm:{$name}@".(Json::nullableString($entry, 'version') ?? '?')] = $notice;
            }
        }
        $lock = Json::read($this->root.'/composer.lock');
        foreach (['packages', 'packages-dev'] as $section) {
            foreach (is_array($lock[$section] ?? null) ? $lock[$section] : [] as $package) {
                $package = is_array($package) ? $package : [];
                $abandoned = $package['abandoned'] ?? false;
                if ($abandoned !== false) {
                    $replacement = is_string($abandoned) ? "use {$abandoned} instead" : 'no replacement named';
                    $found['composer:'.(Json::nullableString($package, 'name') ?? '?')] = "abandoned, {$replacement}";
                }
            }
        }

        $accepted = [];
        $file = $this->root.'/deprecations.json';
        $entries = is_file($file) ? Json::read($file)['accepted'] ?? [] : [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            $entry = is_array($entry) ? $entry : [];
            $package = Json::nullableString($entry, 'package') ?? '';
            if ($package === '' || trim(Json::nullableString($entry, 'reason') ?? '') === '' || preg_match('/^ADR-\d{4}$/', Json::nullableString($entry, 'decision') ?? '') !== 1) {
                $result->fail('deprecations.json: every entry needs package, reason and decision (ADR-NNNN).');

                continue;
            }
            $accepted[$package] = true;
            if (! isset($found[$package])) {
                $result->fail("deprecations.json: {$package} is no longer deprecated; remove the entry.");
            }
        }
        foreach ($found as $package => $notice) {
            if (! isset($accepted[$package])) {
                $result->fail("{$package} is deprecated: {$notice} Upgrade it, or accept it in deprecations.json with a reason and a decision.");
            }
        }

        return $result->metric('deprecated or abandoned', count($found))->metric('accepted', count($accepted));
    }

    /** S2: every PHPStan suppression names the identifier and a reason. */
    public function suppressions(): Result
    {
        $result = new Result('S2 suppressions carry identifier and reason');
        $count = 0;
        foreach (Files::find($this->root, ['app', 'config', 'database', 'routes', 'tools', 'tests', 'bootstrap'], '/\.php$/', ['bootstrap/cache']) as $file) {
            foreach (explode("\n", Files::read($this->root, $file)) as $i => $line) {
                // Only real comments: a line that starts as a comment, or a comment after code.
                if (preg_match('~(?:^\s*(?://|/?\*+|#)|[;,{)]\s*//)\s*@phpstan-ignore(-line|-next-line)?\b(.*)$~', $line, $m) !== 1) {
                    continue;
                }
                $count++;
                if ($m[1] !== '' || preg_match('/^\s+[a-zA-Z][\w.]+(,\s*[a-zA-Z][\w.]+)*\s+\(.{3,}\)/', $m[2]) !== 1) {
                    $result->fail(sprintf('%s:%d: use `@phpstan-ignore <identifier> (<reason>)`.', $file, $i + 1));
                }
            }
        }

        return $result->metric('suppressions', $count);
    }

    /** U1: colours and fonts only as tokens in resources/css/tokens.css; no arbitrary Tailwind values or palette colours. */
    public function tokens(): Result
    {
        $result = new Result('U1 design tokens only');
        $literal = '/#[0-9a-fA-F]{3,8}\b|\b(rgba?|hsla?|oklch|oklab|lab|lch|color-mix)\(/';
        // Arbitrary values that are colours or bare lengths; token-based calc() and grid templates are allowed.
        $arbitrary = '/(?<![\w-])(?!(?:data|aria|group-data|peer-data|has|supports|not|in|nth|min|max|group-has|peer-has)-\[)[a-z][a-z0-9-]*-\[(?:#[^\]]*|(?:rgba?|hsla?|oklch|oklab|color-mix)\([^\]]*|-?[0-9.]+(?:px|rem|em|%|vh|vw|svh|dvh|ch)?)\]/';
        $palette = '/(?<![\w-])(?:[a-z]+:)*(?:text|bg|border|ring|fill|stroke|from|to|via|outline|decoration|shadow|divide|placeholder|caret|accent)-(?:red|green|blue|yellow|orange|amber|lime|emerald|teal|cyan|sky|indigo|violet|purple|fuchsia|pink|rose|slate|gray|zinc|neutral|stone|black|white)(?:-\d{2,3})?(?:\/\d+)?(?![\w-])/';
        $files = Files::find($this->root, ['resources/js', 'resources/css', 'resources/views'], '/\.(svelte|ts|css|php)$/', ['resources/js/actions', 'resources/js/routes', 'resources/js/wayfinder', 'resources/js/types/generated']);
        foreach ($files as $file) {
            if ($file === 'resources/css/tokens.css') {
                continue;
            }
            $text = Files::read($this->root, $file);
            foreach (explode("\n", $text) as $i => $line) {
                $where = sprintf('%s:%d', $file, $i + 1);
                if (preg_match($literal, $line, $m) === 1 && ! str_contains($line, 'token-literal-ok')) {
                    $result->fail("{$where}: colour literal '{$m[0]}' outside tokens.css.");
                }
                if (preg_match($arbitrary, $line, $m) === 1) {
                    $result->fail("{$where}: arbitrary Tailwind value '{$m[0]}'.");
                }
                if (preg_match($palette, $line, $m) === 1) {
                    $result->fail("{$where}: palette colour '{$m[0]}'; use a token (text-foreground, bg-status-…).");
                }
            }
        }

        return $result->metric('files scanned', count($files));
    }

    /** U3: status colour tokens only inside StatusBadge. */
    public function statusColours(): Result
    {
        $result = new Result('U3 status only through StatusBadge');
        foreach (Files::find($this->root, ['resources/js'], '/\.(svelte|ts)$/', ['resources/js/components/ui/status-badge']) as $file) {
            foreach (explode("\n", Files::read($this->root, $file)) as $i => $line) {
                if (preg_match('/(?<![\w-])[a-z]+-status-[a-z]+/', $line, $m) === 1) {
                    $result->fail(sprintf('%s:%d: status colour %s outside StatusBadge.', $file, $i + 1, $m[0]));
                }
            }
        }

        return $result;
    }

    /**
     * U4 for the value colours (ADR-0080 item 11): in both themes every `--value-*` token reaches
     * 3:1 against the page and the card, as a graphical object must (WCAG 2.2, 1.4.11), and only
     * ValueMarker uses them, which writes the label of the value beside the colour.
     */
    public function valueColours(): Result
    {
        $result = new Result('U4 value colours');
        $pairs = 0;
        foreach (Logo::parseTokens(Files::read($this->root, Logo::TOKENS)) as $theme => $tokens) {
            foreach ($tokens as $name => $value) {
                if (! str_starts_with($name, 'value-')) {
                    continue;
                }
                foreach (['background', 'card'] as $surface) {
                    $pairs++;
                    $ratio = Colour::contrast(Colour::parse($value), Colour::parse($tokens[$surface] ?? 'oklch(1 0 0)'));
                    if ($ratio < 3.0) {
                        $result->fail(sprintf('%s theme: --%s against --%s is %.2f:1, below 3.00:1.', $theme, $name, $surface, $ratio));
                    }
                }
            }
        }
        foreach (Files::find($this->root, ['resources/js'], '/\.(svelte|ts)$/', ['resources/js/components/ui/value-marker']) as $file) {
            foreach (explode("\n", Files::read($this->root, $file)) as $i => $line) {
                if (preg_match('/(?<![\w-])[a-z]+-value-(none|\d)(?![\w-])/', $line, $m) === 1) {
                    $result->fail(sprintf('%s:%d: value colour %s outside ValueMarker.', $file, $i + 1, $m[0]));
                }
            }
        }

        return $result->metric('pairs checked', $pairs);
    }

    /** B7: the staff interface has no JSON API: no fetch, axios, XMLHttpRequest or useHttp in resources/js, except files in exclusions.staffJsonRoutes. */
    public function staffApi(): Result
    {
        $result = new Result('B7 no JSON API in the staff interface');
        $allowed = array_map(
            static fn (array $entry): string => Json::string($entry, 'file'),
            Json::list(Json::map(Json::read($this->root.'/guardrails.json'), 'exclusions'), 'staffJsonRoutes'),
        );
        $files = Files::find($this->root, ['resources/js'], '/\.(svelte|ts|js)$/', ['resources/js/actions', 'resources/js/routes', 'resources/js/wayfinder']);
        foreach ($files as $file) {
            if (str_ends_with($file, '.test.ts') || in_array($file, $allowed, true)) {
                continue;
            }
            foreach (explode("\n", Files::read($this->root, $file)) as $i => $line) {
                if (preg_match('/\bfetch\s*\(|\baxios\b|\bXMLHttpRequest\b|\bnew\s+EventSource\b|\buseHttp\b/', $line, $m) === 1) {
                    $result->fail(sprintf('%s:%d: %s; the staff interface talks to the server through Inertia only.', $file, $i + 1, trim($m[0])));
                }
            }
        }

        return $result->metric('files scanned', count($files));
    }

    /** NFR-SEC-040: no secret in the repository. */
    public function secrets(): Result
    {
        $result = new Result('NFR-SEC-040 no secrets in the repository');
        $patterns = [
            'private key' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
            'Laravel application key' => '/APP_KEY=base64:[A-Za-z0-9+\/=]{20,}/',
            'GitHub token' => '/\b(ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{30,}\b|github_pat_[A-Za-z0-9_]{40,}/',
            'AWS access key' => '/\bAKIA[0-9A-Z]{16}\b/',
            'Slack token' => '/\bxox[abposr]-[A-Za-z0-9-]{10,}/',
            'password assignment' => '/^\s*[A-Z_]*(PASSWORD|SECRET|TOKEN)[A-Z_]*\s*=\s*[^\s$#{"\']{6,}\s*$/',
        ];
        $tracked = Git::trackedFiles($this->root);
        $count = 0;
        foreach ($tracked as $file) {
            if (preg_match('/\.(png|jpe?g|gif|ico|woff2?|lock)$|package-lock\.json$|^tests\/Gates\/fixtures\//', $file) === 1 || ! is_file($this->root.'/'.$file)) {
                continue;
            }
            $count++;
            foreach (explode("\n", Files::read($this->root, $file)) as $i => $line) {
                foreach ($patterns as $what => $pattern) {
                    if (preg_match($pattern, $line) === 1 && preg_match('/=\s*(null|false|true|log|sync|local|array|file|database|smtp)\s*$/i', $line) !== 1) {
                        $result->fail(sprintf('%s:%d: looks like a %s.', $file, $i + 1, $what));
                    }
                }
            }
        }
        if (in_array('.env', $tracked, true)) {
            $result->fail('.env is tracked; it holds local secrets and must stay untracked.');
        }

        return $result->metric('files scanned', $count);
    }

    /** U5: every component in components/ui has a component test. */
    public function uiTests(): Result
    {
        $result = new Result('U5 every components/ui component has a test');
        $dirs = Files::glob($this->root.'/resources/js/components/ui/*', GLOB_ONLYDIR);
        foreach ($dirs as $dir) {
            $name = basename($dir);
            $tests = Files::glob($dir.'/*.test.ts');
            if ($tests === []) {
                $result->fail("components/ui/{$name} has no *.test.ts.");

                continue;
            }
            $text = implode("\n", array_map(static fn (string $f): string => (string) file_get_contents($f), $tests));
            if (! str_contains($text, 'expectNoAxeViolations')) {
                $result->fail("components/ui/{$name}: the test does not run axe (expectNoAxeViolations).");
            }
        }

        return $result->metric('ui components', count($dirs));
    }
}
