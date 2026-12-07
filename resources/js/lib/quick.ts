// The quick search as its page shows it and as its address writes it (ADR-0082).
import { joined } from '@/lib/results';
import { ALL_KINDS, searchQuery } from '@/lib/search';

/** The state of a quick search: the text, the kind shown ('' for the overview), the page and the chosen filters. */
export type QuickState = {
    q: string;
    kind: string;
    page: number;
    filters: Record<string, string>;
};

/** A record the search found. */
export type QuickHit = {
    /** What it is: booking, person, building, room, equipment, list or parish. */
    type: string;
    id: number;
    name: string;
    details: string[];
    /** Whether its name holds every word of the text. */
    named: boolean;
    /** For a booking: its start in Unix seconds. */
    start: number | null;
    /** For a booking: whether it has ended. */
    ended: boolean;
    /** For a booking: its kind. */
    tag: string | null;
};

/** The filters in the order they are offered and written (ADR-0082 items 2 and 10). */
export const FILTERS = ['fk', 'fw', 'fp', 'fr', 'fn'];

/** Up to this many hits a count is stated exactly (FR-SRC-029 criterion 4). */
export const EXACT = 1000;

/** The criterion that asks for the bookings of a record, by the type of the record. */
const BOOKINGS_OF: Record<string, string> = {
    person: 'involved_persons',
    building: 'buildings',
    room: 'rooms',
    equipment: 'equipment',
    parish: 'parishes',
};

/** The query of a quick search; the first page and an absent filter are not written. */
export function quickQuery(state: QuickState): string {
    const parts: [string, string][] = [];
    const text = state.q.trim();

    if (text !== '') {
        parts.push(['q', text]);
    }

    if (state.kind !== '') {
        parts.push(['kind', state.kind]);

        for (const filter of FILTERS) {
            const value = state.filters[filter] ?? '';

            if (value !== '') {
                parts.push([filter, value]);
            }
        }

        if (state.page > 1) {
            parts.push(['page', String(state.page)]);
        }
    }

    return parts
        .map(
            ([key, value]) =>
                `${encodeURIComponent(key)}=${encodeURIComponent(value)}`,
        )
        .join('&');
}

/** The state with a filter chosen, or removed when the value is empty; either returns to the first page. */
export function filtered(
    state: QuickState,
    filter: string,
    value: string,
): QuickState {
    const filters = { ...state.filters };

    if (value === '') {
        delete filters[filter];
    } else {
        filters[filter] = value;
    }

    return { ...state, page: 1, filters };
}

/** The state that shows one kind, or the overview for '': from its first page and without filters. */
export function ofKind(state: QuickState, kind: string): QuickState {
    return { ...state, kind, page: 1, filters: {} };
}

/**
 * Where a hit leads: a booking and a list to their pages, every other record to the bookings
 * that name it, as a criteria search.
 *
 * @param addresses the pages of the application: of a booking, of a list and of the criteria search
 * @param from the address of the result, for the way back from a booking
 */
export function hitAddress(
    hit: QuickHit,
    addresses: {
        booking: (id: number) => string;
        list: (id: number) => string;
        criteria: string;
    },
    from: string,
): string {
    if (hit.type === 'booking') {
        return joined(
            addresses.booking(hit.id),
            `from=${encodeURIComponent(from)}`,
        );
    }

    if (hit.type === 'list') {
        return addresses.list(hit.id);
    }

    const attribute = BOOKINGS_OF[hit.type];

    return attribute === undefined
        ? addresses.criteria
        : joined(
              addresses.criteria,
              searchQuery({
                  kinds: ALL_KINDS,
                  rows: [
                      {
                          a: attribute,
                          o: 'contains_any_of',
                          l: 'and',
                          v: [String(hit.id)],
                          r: null,
                      },
                  ],
              }),
          );
}

/** Whether the bookings that have ended begin with this hit of a page (FR-SRC-027 criterion 6). */
export function endedBegin(
    hits: readonly QuickHit[],
    position: number,
): boolean {
    const hit = hits[position];

    return (
        hit !== undefined &&
        hit.ended &&
        (position === 0 || hits[position - 1]?.ended !== true)
    );
}

/**
 * The pages a pager names: the first, the last, the current one and its neighbours, with null
 * where pages are left out.
 */
export function pagerPages(page: number, pages: number): (number | null)[] {
    const named: (number | null)[] = [];
    let last = 0;

    for (let number = 1; number <= pages; number++) {
        if (number === 1 || number === pages || Math.abs(number - page) <= 1) {
            if (number - last > 1) {
                named.push(null);
            }

            named.push(number);
            last = number;
        }
    }

    return named;
}

/** Whether a key pressed on this target is typed into a field, so that it is no shortcut. */
export function typing(target: EventTarget | null): boolean {
    return (
        target instanceof Element &&
        target.closest(
            'input, textarea, select, [contenteditable]:not([contenteditable="false"])',
        ) !== null
    );
}
