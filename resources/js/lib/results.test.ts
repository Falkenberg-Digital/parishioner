import { describe, expect, it } from 'vitest';
import {
    joined,
    narrowed,
    nextSort,
    pageWithin,
    separators,
    sortedBy,
    unnarrowed,
    viewQuery,
} from './results';
import type { ViewState } from './results';

const view: ViewState = {
    sort: '',
    page: 1,
    size: 50,
    past: false,
    pastDefault: false,
    q: '',
    parish: null,
    from: null,
    until: null,
    sep: '',
    stat: '',
    colour: '',
    cols: '',
    sizes: [25, 50, 100, 200],
};

describe('the address of a result view', () => {
    it('leaves out what equals the default @FR-LST-062', () => {
        expect(viewQuery(view)).toBe('');
        expect(viewQuery({ ...view, past: true, pastDefault: true })).toBe('');
        expect(viewQuery({ ...view, q: '  ', from: '', until: '' })).toBe('');
    });

    it('names order, narrowing, page and size @FR-LST-062 @FR-SRC-018', () => {
        expect(
            viewQuery({
                ...view,
                cols: 'start,title',
                sort: '-rooms,start',
                past: true,
                q: ' Chor & Orgel ',
                parish: 4,
                from: '2027-01-01',
                until: '2027-01-31',
                page: 3,
                size: 25,
            }),
        ).toBe(
            'cols=start%2Ctitle&sort=-rooms%2Cstart&past=1&q=Chor%20%26%20Orgel&parish=4&from=2027-01-01&until=2027-01-31&page=3&size=25',
        );
        expect(viewQuery({ ...view, past: false, pastDefault: true })).toBe(
            'past=0',
        );
        // The colour rule a reader chose is part of the address (FR-SER-016).
        expect(viewQuery({ ...view, colour: 'series_member', page: 2 })).toBe(
            'colour=series_member&page=2',
        );
    });

    it('joins an address and its queries', () => {
        expect(joined('/lists/3')).toBe('/lists/3');
        expect(joined('/lists/3', '', '')).toBe('/lists/3');
        expect(joined('/search', 'kinds=event', '', 'page=2')).toBe(
            '/search?kinds=event&page=2',
        );
    });

    it('knows whether a view narrows its result @FR-LST-046', () => {
        expect(narrowed(view)).toBe(false);
        expect(narrowed({ ...view, sort: 'title', page: 2, size: 25 })).toBe(
            false,
        );
        expect(narrowed({ ...view, q: 'Chor' })).toBe(true);
        expect(narrowed({ ...view, q: ' ' })).toBe(false);
        expect(narrowed({ ...view, parish: 1 })).toBe(true);
        expect(narrowed({ ...view, from: '2027-01-01' })).toBe(true);
        expect(narrowed({ ...view, until: '2027-01-01' })).toBe(true);
        expect(narrowed({ ...view, from: '', until: '' })).toBe(false);
        expect(narrowed({ ...view, past: true })).toBe(true);
        expect(narrowed({ ...view, past: true, pastDefault: true })).toBe(
            false,
        );
    });

    it('drops the narrowing and keeps the order and the size', () => {
        expect(
            unnarrowed({
                ...view,
                sort: 'title',
                size: 25,
                page: 4,
                q: 'Chor',
                parish: 2,
                from: '2027-01-01',
                until: '2027-01-31',
                past: true,
            }),
        ).toEqual({ ...view, sort: 'title', size: 25 });
    });
});

describe('sorting by a column', () => {
    const start = [{ attribute: 'start', descending: false }];

    it('says how a column is sorted by the first criterion @FR-LST-043', () => {
        expect(sortedBy(start, 'start')).toBe('ascending');
        expect(
            sortedBy([{ attribute: 'start', descending: true }], 'start'),
        ).toBe('descending');
        expect(sortedBy(start, 'title')).toBe('none');
        expect(sortedBy([], 'title')).toBe('none');
        expect(
            sortedBy(
                [
                    { attribute: 'rooms', descending: false },
                    { attribute: 'title', descending: true },
                ],
                'title',
            ),
        ).toBe('none');
    });

    it('goes ascending and then descending by a column @FR-LST-043', () => {
        const byTitle = [{ attribute: 'title', descending: false }];
        const byTitleDown = [{ attribute: 'title', descending: true }];

        expect(nextSort(start, start, 'title')).toBe('title');
        expect(nextSort(byTitle, start, 'title')).toBe('-title');
        expect(nextSort(byTitleDown, start, 'title')).toBe('title');
    });

    it('does not write an order that equals the stored one', () => {
        const down = [{ attribute: 'start', descending: true }];

        expect(nextSort(start, start, 'start')).toBe('-start');
        expect(nextSort(down, start, 'start')).toBe('');
        expect(nextSort(down, down, 'start')).toBe('start');
        expect(nextSort(start, down, 'start')).toBe('');
        expect(
            nextSort(
                [{ attribute: 'title', descending: false }],
                start,
                'start',
            ),
        ).toBe('');
    });

    it('starts over on a column of an order with several criteria', () => {
        const stored = [
            { attribute: 'rooms', descending: false },
            { attribute: 'start', descending: false },
        ];

        expect(nextSort(stored, stored, 'rooms')).toBe('rooms');
        expect(nextSort(stored, stored, 'start')).toBe('start');
    });
});

describe('going to a page', () => {
    it('stays within the pages there are @FR-LST-045', () => {
        expect(pageWithin(3, 5)).toBe(3);
        expect(pageWithin(0, 5)).toBe(1);
        expect(pageWithin(-2, 5)).toBe(1);
        expect(pageWithin(9, 5)).toBe(5);
        expect(pageWithin(2.7, 5)).toBe(2);
        expect(pageWithin(Number.NaN, 5)).toBe(1);
        expect(pageWithin(1, 0)).toBe(1);
    });
});

describe('separators and the statistic in the address', () => {
    it('writes the separators asked for and the column that is counted @FR-LST-050 @FR-LST-062', () => {
        expect(separators(false, false)).toBe('');
        expect(separators(true, false)).toBe('week');
        expect(separators(false, true)).toBe('month');
        expect(separators(true, true)).toBe('week,month');
        expect(
            viewQuery({
                ...view,
                sep: 'week,month',
                stat: 'rooms',
                until: '2027-01-31',
                page: 2,
            }),
        ).toBe('until=2027-01-31&sep=week%2Cmonth&stat=rooms&page=2');
        // Narrowing less keeps how the result is separated and counted.
        expect(
            unnarrowed({ ...view, q: 'a', sep: 'week', stat: 'rooms' }),
        ).toMatchObject({ q: '', sep: 'week', stat: 'rooms' });
    });
});
