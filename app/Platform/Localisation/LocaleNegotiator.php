<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/**
 * Chooses the interface language of a request from its Accept-Language header (RFC 9110,
 * section 12.5.4) among the shipped locales (ADR-0010). Language ranges are compared by their
 * primary subtag; the highest quality wins, ties go to the earlier range, and nothing acceptable
 * yields the fallback. Phase P1 adds the user's and the tenant's choice in front of this.
 */
final readonly class LocaleNegotiator
{
    /**
     * @param  list<string>  $available  locale codes such as `en`, `de` or `en_XA`
     */
    public function __construct(private array $available, private string $fallback) {}

    public function negotiate(?string $header): string
    {
        $best = null;
        $bestQuality = 0.0;

        foreach ($this->ranges($header ?? '') as [$range, $quality]) {
            $match = $this->match($range);
            if ($match !== null && $quality > $bestQuality) {
                $best = $match;
                $bestQuality = $quality;
            }
        }

        return $best ?? $this->fallback;
    }

    /** @return list<array{string, float}> */
    private function ranges(string $header): array
    {
        $ranges = [];
        foreach (explode(',', $header) as $part) {
            $pieces = explode(';', trim($part));
            $range = strtolower(trim($pieces[0]));
            if ($range === '' || $range === '*') {
                continue;
            }
            $quality = 1.0;
            foreach (array_slice($pieces, 1) as $parameter) {
                if (preg_match('/^\s*q\s*=\s*([01](?:\.\d{0,3})?)\s*$/i', $parameter, $m) === 1) {
                    $quality = (float) $m[1];
                }
            }
            $ranges[] = [$range, $quality];
        }

        return $ranges;
    }

    private function match(string $range): ?string
    {
        $normalised = str_replace('-', '_', $range);
        foreach ($this->available as $locale) {
            if (strtolower($locale) === $normalised) {
                return $locale;
            }
        }
        $primary = explode('_', $normalised)[0];
        foreach ($this->available as $locale) {
            if (strtolower($locale) === $primary) {
                return $locale;
            }
        }

        return null;
    }
}
