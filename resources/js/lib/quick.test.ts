import { describe, expect, it } from 'vitest';
import {
    endedBegin,
    filtered,
    hitAddress,
    ofKind,
    pagerPages,
    quickQuery,
    typing,
} from './quick';
import type { QuickHit, QuickState } from './quick';

const state = (given: Partial<QuickState> = {}): QuickState => ({
    q: 'saal',
    kind: '',
    page: 1,
    filters: {},
    ...given,
});

const hit = (given: Partial<QuickHit> = {}): QuickHit => ({
    type: 'booking',
    id: 7,
    name: 'Chorprobe',
    details: [],
    named: true,
    start: null,
    ended: false,
    tag: 'event',
    ...given,
});

describe('quickQuery @FR-SRC-030', () => {
    it('writes the text alone for the overview', () => {
        expect(quickQuery(state())).toBe('q=saal');
        expect(quickQuery(state({ q: '  Chor & Orgel ' }))).toBe(
            'q=Chor%20%26%20Orgel',
        );
    });

    it('writes nothing for a search without text', () => {
        expect(quickQuery(state({ q: '  ' }))).toBe('');
    });

    it('writes the kind, the chosen filters in their order and a later page', () => {
        expect(
            quickQuery(
                state({
                    kind: 'bookings',
                    page: 3,
                    filters: { fr: '4', fk: 'event', fw: '' },
                }),
            ),
        ).toBe('q=saal&kind=bookings&fk=event&fr=4&page=3');
        expect(quickQuery(state({ kind: 'people', page: 1 }))).toBe(
            'q=saal&kind=people',
        );
        expect(quickQuery(state({ kind: 'people', page: 2 }))).toBe(
            'q=saal&kind=people&page=2',
        );
    });

    it('keeps filters and the page out of the overview, which has neither', () => {
        expect(quickQuery(state({ page: 4, filters: { fk: 'event' } }))).toBe(
            'q=saal',
        );
    });
});

describe('filtered @FR-SRC-028 @FR-SRC-029', () => {
    it('chooses a filter and returns to the first page', () => {
        const before = state({
            kind: 'bookings',
            page: 5,
            filters: { fk: 'event' },
        });
        const after = filtered(before, 'fp', '2');

        expect(after).toEqual({
            q: 'saal',
            kind: 'bookings',
            page: 1,
            filters: { fk: 'event', fp: '2' },
        });
        expect(before.filters).toEqual({ fk: 'event' });
    });

    it('removes a filter on its own and returns to the first page', () => {
        const after = filtered(
            state({
                kind: 'bookings',
                page: 2,
                filters: { fk: 'event', fp: '2' },
            }),
            'fk',
            '',
        );

        expect(after.filters).toEqual({ fp: '2' });
        expect(after.page).toBe(1);
    });
});

describe('ofKind @FR-SRC-026', () => {
    it('shows a kind from its first page, without the filters of another', () => {
        expect(
            ofKind(
                state({ kind: 'bookings', page: 3, filters: { fk: 'event' } }),
                'people',
            ),
        ).toEqual({ q: 'saal', kind: 'people', page: 1, filters: {} });
        expect(ofKind(state({ kind: 'people', page: 2 }), '')).toEqual(state());
    });
});

describe('hitAddress @FR-SRC-026', () => {
    const addresses = {
        booking: (id: number) => `/bookings/${id}`,
        list: (id: number) => `/lists/${id}`,
        criteria: '/search/advanced',
    };

    it('leads from a booking to its page, with the way back to the result', () => {
        expect(
            hitAddress(hit(), addresses, '/search?q=a b&kind=bookings'),
        ).toBe('/bookings/7?from=%2Fsearch%3Fq%3Da%20b%26kind%3Dbookings');
    });

    it('leads from a list to its page', () => {
        expect(
            hitAddress(hit({ type: 'list', id: 3 }), addresses, '/search'),
        ).toBe('/lists/3');
    });

    it.each([
        ['person', 'involved_persons'],
        ['building', 'buildings'],
        ['room', 'rooms'],
        ['equipment', 'equipment'],
        ['parish', 'parishes'],
    ])('leads from a %s to the bookings that name it', (type, attribute) => {
        expect(hitAddress(hit({ type, id: 12 }), addresses, '/search')).toBe(
            `/search/advanced?c%5B0%5D%5Ba%5D=${attribute}&c%5B0%5D%5Bo%5D=contains_any_of&c%5B0%5D%5Bv%5D%5B0%5D=12`,
        );
    });

    it('leads from a record it does not know to the criteria search', () => {
        expect(hitAddress(hit({ type: 'post' }), addresses, '/search')).toBe(
            '/search/advanced',
        );
    });
});

describe('endedBegin @FR-SRC-027', () => {
    const hits = [
        hit({ id: 1 }),
        hit({ id: 2, ended: true }),
        hit({ id: 3, ended: true }),
        hit({ id: 4 }),
        hit({ id: 5, ended: true }),
    ];

    it('marks the first ended booking after one that has not ended', () => {
        expect(hits.map((_, position) => endedBegin(hits, position))).toEqual([
            false,
            true,
            false,
            false,
            true,
        ]);
    });

    it('marks an ended booking that opens a page', () => {
        expect(endedBegin([hit({ ended: true })], 0)).toBe(true);
        expect(endedBegin([hit()], 0)).toBe(false);
    });

    it('marks nothing where there is no hit', () => {
        expect(endedBegin([], 0)).toBe(false);
        expect(endedBegin(hits, 9)).toBe(false);
    });
});

describe('pagerPages @FR-SRC-029', () => {
    it('names every page of a short result', () => {
        expect(pagerPages(1, 1)).toEqual([1]);
        expect(pagerPages(2, 4)).toEqual([1, 2, 3, 4]);
    });

    it('names the ends, the current page and its neighbours of a long one', () => {
        expect(pagerPages(1, 9)).toEqual([1, 2, null, 9]);
        expect(pagerPages(5, 9)).toEqual([1, null, 4, 5, 6, null, 9]);
        expect(pagerPages(9, 9)).toEqual([1, null, 8, 9]);
        expect(pagerPages(3, 9)).toEqual([1, 2, 3, 4, null, 9]);
        expect(pagerPages(7, 9)).toEqual([1, null, 6, 7, 8, 9]);
    });
});

describe('typing @FR-SRC-024', () => {
    const element = (html: string): Element => {
        const holder = document.createElement('div');
        holder.innerHTML = html;

        return holder.firstElementChild as Element;
    };

    it.each([
        '<input>',
        '<textarea></textarea>',
        '<select></select>',
        '<div contenteditable="true"></div>',
        '<div contenteditable></div>',
    ])('takes a key in %s as typed', (html) => {
        expect(typing(element(html))).toBe(true);
    });

    it('takes a key inside an editable region as typed', () => {
        expect(
            typing(
                element('<div contenteditable="true"><b>x</b></div>')
                    .firstElementChild,
            ),
        ).toBe(true);
    });

    it('takes a key anywhere else as a shortcut', () => {
        expect(typing(element('<button></button>'))).toBe(false);
        expect(typing(element('<div contenteditable="false"></div>'))).toBe(
            false,
        );
        expect(typing(null)).toBe(false);
        expect(typing(window)).toBe(false);
    });
});
