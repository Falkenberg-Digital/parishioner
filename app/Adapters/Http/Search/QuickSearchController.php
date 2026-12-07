<?php

declare(strict_types=1);

namespace App\Adapters\Http\Search;

use App\Adapters\Http\Lists\ListReaders;
use App\Platform\Search\SearchFacet;
use App\Platform\Search\SearchHit;
use App\Platform\Search\SearchQuestion;
use App\Platform\Search\SearchReader;
use App\Platform\Search\SearchSource;
use App\Platform\Search\SearchWords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The quick search (FR-SRC-024 to FR-SRC-031, ADR-0082): one page whose address holds a free text,
 * the kind shown, the filters and the page. Without a kind it shows the first hits of every kind
 * that has one; with a kind, a page of its hits and the filters its source offers. It asks every
 * registered source and knows none of them by name; nothing is stored.
 */
final readonly class QuickSearchController
{
    /** How many hits of each kind the overview shows (ADR-0082 item 7). */
    public const int OVERVIEW = 5;

    /** The hits of one kind on a page (FR-SRC-029). */
    public const int SIZE = 25;

    private const int TEXT = 200;

    private const array FILTERS = [BookingSource::BY_KIND, BookingSource::BY_PERIOD, BookingSource::BY_PARISH, BookingSource::BY_ROOM, BookingSource::BY_PERSON];

    /** @param  iterable<SearchSource>  $sources  in the order of ADR-0082 item 4 */
    public function __construct(private iterable $sources, private ListReaders $readers, private CriteriaAddress $criteria) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $query = $request->query();
        // An address of the criteria search from before ADR-0082 keeps working (item 2).
        if (isset($query['c']) || isset($query['kinds'])) {
            return redirect()->route('search.advanced', $query);
        }
        $sources = [];
        foreach ($this->sources as $source) {
            $sources[$source->kind()] = $source;
        }
        $given = self::read($query, array_keys($sources));
        $reader = $this->readers->of($request);
        $words = SearchWords::of($given['q']);
        $question = new SearchQuestion($words, new SearchReader($reader->account, $reader->person, $reader->administers));

        $groups = [];
        $kinds = [];
        if ($words !== []) {
            foreach ($sources as $kind => $source) {
                $page = $source->find($question, 0, $given['kind'] === '' ? self::OVERVIEW : 1);
                if ($page->total > 0) {
                    $groups[] = ['kind' => $kind, 'total' => $page->total, 'named' => $page->hits[0]->named, 'hits' => array_map(self::hit(...), $page->hits)];
                }
            }
            // The kinds are offered in their fixed order (item 4).
            $kinds = array_map(static fn (array $group): array => ['kind' => $group['kind'], 'total' => $group['total']], $groups);
            // In the overview the kinds whose best hit matches by name come first; otherwise the fixed order holds (item 7).
            usort($groups, static fn (array $one, array $other): int => $other['named'] <=> $one['named']);
        }

        $shown = $sources[$given['kind']] ?? null;
        $result = null;
        if ($shown !== null && $words !== []) {
            $asked = $question->filtered($given['filters']);
            $total = $shown->find($asked, 0, 0)->total;
            $pages = max(1, (int) ceil($total / self::SIZE));
            // A page beyond the last shows the last (item 8).
            $page = min($given['page'], $pages);
            $result = [
                'kind' => $given['kind'],
                'total' => $total,
                'page' => $page,
                'pages' => $pages,
                'size' => self::SIZE,
                'hits' => array_map(self::hit(...), $shown->find($asked, ($page - 1) * self::SIZE, self::SIZE)->hits),
                'facets' => array_map(static fn (SearchFacet $facet): array => ['name' => $facet->name, 'values' => $facet->values], $shown->facets($asked)),
                // The booking hits carried over into the criteria search (FR-SRC-031, item 11).
                'criteria' => $given['kind'] === BookingSource::KIND ? $this->criteria->of($given['q'], $given['filters']) : null,
            ];
        }

        return Inertia::render('search/Quick', [
            'search' => ['q' => $given['q'], 'kind' => $given['kind'], 'page' => $given['page'], 'filters' => (object) $given['filters']],
            'searched' => $words !== [],
            'kinds' => $kinds,
            'groups' => $given['kind'] === '' ? array_map(static fn (array $group): array => ['kind' => $group['kind'], 'total' => $group['total'], 'hits' => $group['hits']], $groups) : [],
            'result' => $result,
        ]);
    }

    /**
     * The state the address names.
     *
     * @param  array<array-key, mixed>  $query
     * @param  list<string>  $kinds  the kinds that are searched
     * @return array{q: string, kind: string, page: int, filters: array<string, string>}
     *
     * @throws BadRequestHttpException for a parameter the page does not know or cannot read
     */
    private static function read(array $query, array $kinds): array
    {
        $given = [];
        foreach (['q', 'kind', 'page', ...self::FILTERS] as $key) {
            $value = $query[$key] ?? '';
            if (! is_string($value)) {
                throw new BadRequestHttpException;
            }
            $given[$key] = trim($value);
        }
        $filters = array_filter(array_intersect_key($given, array_flip(self::FILTERS)), static fn (string $value): bool => $value !== '');
        $valid = count($query) === count(array_intersect_key($query, $given))
            && mb_strlen($given['q']) <= self::TEXT
            && ($given['kind'] === '' || in_array($given['kind'], $kinds, true))
            && ($given['page'] === '' || (ctype_digit($given['page']) && strlen($given['page']) < 10))
            && array_all($filters, static fn (string $value): bool => preg_match('/^[a-z0-9_]{1,40}$/D', $value) === 1)
            // Filters belong to the hits of one kind (item 10).
            && ($filters === [] || $given['kind'] !== '');
        if (! $valid) {
            throw new BadRequestHttpException;
        }

        return ['q' => $given['q'], 'kind' => $given['kind'], 'page' => max(1, (int) $given['page']), 'filters' => $filters];
    }

    /** @return array<string, mixed> */
    private static function hit(SearchHit $hit): array
    {
        return [
            'type' => $hit->type,
            'id' => $hit->id,
            'name' => $hit->name,
            'details' => $hit->details,
            'named' => $hit->named,
            'start' => $hit->start,
            'ended' => $hit->ended,
            'tag' => $hit->tag,
        ];
    }
}
