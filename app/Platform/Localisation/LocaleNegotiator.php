<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

/**
 * Chooses the interface language of a request from its Accept-Language header (RFC 9110,
 * section 12.5.4) among the shipped locales (ADR-0010). Language ranges are compared by their
 * primary subtag; the highest quality wins, ties go to the earlier range, and nothing acceptable
 * yields the fallback. An account's own language comes first (ADR-0038 item 3).
 */
final readonly class LocaleNegotiator
{
    /**
     * @param  list<string>  $available  locale codes such as `en`, `de` or `en_XA`
     */
    public function __construct(private array $available, private string $fallback) {}

    /**
     * The account's language when it is available, the fallback when it is set but not available
     * (NFR-I18N-002 criterion 2), otherwise the best match of the header.
     */
    public function choose(?string $accountLanguage, ?string $header): string
    {
        if ($accountLanguage !== null) {
            return in_array($accountLanguage, $this->available, true) ? $accountLanguage : $this->fallback;
        }

        return $this->negotiate($header);
    }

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
            $parameters = explode(';', $part);
            $range = strtolower(trim(array_shift($parameters)));
            if ($range === '' || $range === '*') {
                continue;
            }
            $quality = 1.0;
            foreach ($parameters as $parameter) {
                $quality = $this->quality($parameter) ?? $quality;
            }
            $ranges[] = [$range, $quality];
        }

        return $ranges;
    }

    /** The weight of a `q=` parameter, or null for any other parameter. */
    private function quality(string $parameter): ?float
    {
        return preg_match('/^\s*q\s*=\s*([01](?:\.\d{0,3})?)\s*$/i', $parameter, $m) === 1 ? (float) $m[1] : null;
    }

    private function match(string $range): ?string
    {
        $normalised = str_replace('-', '_', $range);

        return $this->find($normalised) ?? $this->find(explode('_', $normalised)[0]);
    }

    private function find(string $code): ?string
    {
        foreach ($this->available as $locale) {
            if (strtolower($locale) === $code) {
                return $locale;
            }
        }

        return null;
    }
}
