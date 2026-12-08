// The result view of a list or a search as its address writes it (ADR-0080 items 5 to 7).

export type Sort = { attribute: string; descending: boolean };

/** How a reader looks at a result: what its address holds beside the list or the search. */
export type ViewState = {
    /** Attribute names separated by commas, a leading `-` for descending; empty for the stored order. */
    sort: string;
    page: number;
    size: number;
    past: boolean;
    /** Whether past bookings are included when the address does not say. */
    pastDefault: boolean;
    q: string;
    parish: number | null;
    from: string | null;
    until: string | null;
    /** `week`, `month` or `week,month`: the separator rows of the result; empty for none. */
    sep: string;
    /** The attribute of the column whose micro statistic is open; empty for none. */
    stat: string;
    /** The colour rule the reader chose in place of the one of the list; empty for none. */
    colour: string;
    /** The columns of a search, separated by commas; empty for the default ones. */
    cols: string;
    sizes: number[];
    /** Whether the address asked for more rows than the largest page holds. */
    limited?: boolean;
};

export type Cell = {
    t: string;
    v: number | string;
    /** The states of a cell that shows them, each with its label and its tone. */
    badges?: {
        label: string;
        tone: 'neutral' | 'info' | 'success' | 'warning' | 'danger';
    }[];
    /** The persons of a cell that names them, each of whom opens their card. */
    people?: { id: number; name: string; note?: string }[];
};

export type ResultColumn = {
    attribute: string;
    label: string;
    width: string;
    sortable: boolean;
    /** Whether the column offers a micro statistic. */
    counted: boolean;
};

/** The colour of a value: the token 0 is the neutral one, and the label always goes with it. */
export type Colour = { token: number; label: string };

export const DEFAULT_SIZE = 50;

/**
 * The part of an address that names a view. What equals the default is left out: the stored
 * order, the first page, the default page size, and past bookings as the result has them.
 */
export function viewQuery(view: ViewState): string {
    const parts: [string, string][] = [];

    if (view.cols !== '') {
        parts.push(['cols', view.cols]);
    }

    if (view.sort !== '') {
        parts.push(['sort', view.sort]);
    }

    if (view.past !== view.pastDefault) {
        parts.push(['past', view.past ? '1' : '0']);
    }

    if (view.q.trim() !== '') {
        parts.push(['q', view.q.trim()]);
    }

    if (view.parish !== null) {
        parts.push(['parish', String(view.parish)]);
    }

    if (view.from !== null && view.from !== '') {
        parts.push(['from', view.from]);
    }

    if (view.until !== null && view.until !== '') {
        parts.push(['until', view.until]);
    }

    if (view.sep !== '') {
        parts.push(['sep', view.sep]);
    }

    if (view.stat !== '') {
        parts.push(['stat', view.stat]);
    }

    if (view.colour !== '') {
        parts.push(['colour', view.colour]);
    }

    if (view.page > 1) {
        parts.push(['page', String(view.page)]);
    }

    if (view.size !== DEFAULT_SIZE) {
        parts.push(['size', String(view.size)]);
    }

    return parts
        .map(
            ([key, value]) =>
                `${encodeURIComponent(key)}=${encodeURIComponent(value)}`,
        )
        .join('&');
}

/** An address and the queries that follow it; an empty query adds nothing. */
export function joined(base: string, ...queries: string[]): string {
    const query = queries.filter((part) => part !== '').join('&');

    return query === '' ? base : `${base}?${query}`;
}

/** Whether the view narrows its result (ADR-0080 item 6). */
export function narrowed(view: ViewState): boolean {
    return (
        view.q.trim() !== '' ||
        view.parish !== null ||
        (view.from ?? '') !== '' ||
        (view.until ?? '') !== '' ||
        view.past !== view.pastDefault
    );
}

/** The view without its narrowing, on the first page. */
export function unnarrowed(view: ViewState): ViewState {
    return {
        ...view,
        q: '',
        parish: null,
        from: null,
        until: null,
        past: view.pastDefault,
        page: 1,
    };
}

/** How a column is sorted by the first sort criterion, as `aria-sort` says it. */
export function sortedBy(
    sort: readonly Sort[],
    attribute: string,
): 'ascending' | 'descending' | 'none' {
    const first = sort[0];

    if (first === undefined || first.attribute !== attribute) {
        return 'none';
    }

    return first.descending ? 'descending' : 'ascending';
}

function written(sort: readonly Sort[]): string {
    return sort
        .map((level) => (level.descending ? '-' : '') + level.attribute)
        .join(',');
}

/**
 * The `sort` of the address after a click on a column heading (FR-LST-043): ascending by the
 * column, and descending when it already is ascending by it alone. An order that equals the
 * stored one is not written.
 */
export function nextSort(
    sort: readonly Sort[],
    stored: readonly Sort[],
    attribute: string,
): string {
    const ascending =
        sort.length === 1 && sortedBy(sort, attribute) === 'ascending';
    const next = ascending ? `-${attribute}` : attribute;

    return next === written(stored) ? '' : next;
}

/** The page a reader asked to go to, kept within the pages there are. */
export function pageWithin(asked: number, pages: number): number {
    if (!Number.isFinite(asked)) {
        return 1;
    }

    return Math.min(Math.max(1, Math.trunc(asked)), Math.max(1, pages));
}

/** The `sep` of the address for the separators asked for: weeks, months, both or none. */
export function separators(weeks: boolean, months: boolean): string {
    return [weeks ? 'week' : '', months ? 'month' : '']
        .filter((unit) => unit !== '')
        .join(',');
}

/** Whether a reader may keep these columns as their own: one to `max`, none twice (FR-LST-063). */
export function keepable(columns: readonly string[], max: number): boolean {
    return (
        columns.length > 0 &&
        columns.length <= max &&
        new Set(columns).size === columns.length
    );
}
