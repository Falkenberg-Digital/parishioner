// The ad-hoc search as its page edits it and as its address writes it (ADR-0078).

/** An entry of the criteria catalog as the search page receives it. */
export type SearchCriterion = {
    name: string;
    label: string;
    section: string;
    type: string;
    operators: string[];
    kinds: string[];
    /** The name of the set its values are chosen from, or null when they are typed. */
    choices: string | null;
    /** False for a deactivated entry, which a stored definition may still name. */
    active?: boolean;
};

export type Choice = { value: number | string; label: string };

/** One row of criteria: attribute, operator, linkage to the row before, values and role. */
export type SearchRow = {
    a: string;
    o: string;
    l: string;
    v: string[];
    r: string | null;
};

export type SearchState = {
    kinds: string[];
    rows: SearchRow[];
    page: number;
    size: number;
};

export const ALL_KINDS = ['event', 'rental', 'blocked_period'];

export const DEFAULT_SIZE = 50;

const NO_VALUE = ['is_empty', 'is_not_empty', 'is_true', 'is_false'];

const MANY_VALUES = [
    'is_one_of',
    'is_none_of',
    'contains_any_of',
    'contains_all_of',
    'contains_none_of',
];

/** How many values an operator takes (ADR-0077 item 1). */
export function valueCount(operator: string): 'none' | 'one' | 'two' | 'many' {
    if (NO_VALUE.includes(operator)) {
        return 'none';
    }

    if (MANY_VALUES.includes(operator)) {
        return 'many';
    }

    return operator === 'between' ? 'two' : 'one';
}

function blanks(operator: string): string[] {
    const count = valueCount(operator);

    return count === 'two' ? ['', ''] : count === 'one' ? [''] : [];
}

/** A new row for an attribute: its first operator and no value yet (FR-SRC-006 criterion 6). */
export function rowFor(entry: SearchCriterion): SearchRow {
    const operator = entry.operators[0] ?? '';

    return {
        a: entry.name,
        o: operator,
        l: 'and',
        v: blanks(operator),
        r: null,
    };
}

/**
 * The row with another operator. Its values stay when the new operator takes as many, otherwise
 * they start empty.
 */
export function withOperator(row: SearchRow, operator: string): SearchRow {
    const keeps = valueCount(row.o) === valueCount(operator);

    return { ...row, o: operator, v: keeps ? row.v : blanks(operator) };
}

/** The entries offered for at least one of the selected kinds (FR-SRC-007). */
export function offeredFor(
    criteria: readonly SearchCriterion[],
    kinds: readonly string[],
): SearchCriterion[] {
    return criteria.filter((entry) =>
        entry.kinds.some((kind) => kinds.includes(kind)),
    );
}

/** The rows with one inserted before `position`, or added at the end. */
export function inserted(
    rows: readonly SearchRow[],
    position: number,
    row: SearchRow,
): SearchRow[] {
    return [...rows.slice(0, position), row, ...rows.slice(position)];
}

/** The rows without the one at `position`; the others keep their order and content. */
export function without(
    rows: readonly SearchRow[],
    position: number,
): SearchRow[] {
    return rows.filter((_, index) => index !== position);
}

/** The rows `from` to before `to`, and the number of their priority group, or null. */
export type Segment = { from: number; to: number; group: number | null };

/**
 * The rows in the blocks they are evaluated in (ADR-0077 item 3): a row and the prioritised rows
 * that follow it are one priority group, numbered from 1; every other row stands alone.
 */
export function segments(rows: readonly SearchRow[]): Segment[] {
    const found: Segment[] = [];
    let groups = 0;

    rows.forEach((row, index) => {
        const last = found[found.length - 1];

        if (
            index > 0 &&
            row.l.startsWith('prioritised_') &&
            last !== undefined
        ) {
            if (last.group === null) {
                groups += 1;
                last.group = groups;
            }

            last.to = index + 1;
        } else {
            found.push({ from: index, to: index + 1, group: null });
        }
    });

    return found;
}

/** The days a relative date lies from today, or null for a fixed date. */
export function relativeDays(value: string): number | null {
    const match = /^today(?:([+-])(\d{1,5}))?$/.exec(value);

    if (match === null) {
        return null;
    }

    const days = Number(match[2] ?? 0);

    return match[1] === '-' ? -days : days;
}

/** The relative date `days` from today as a definition writes it (ADR-0077 item 4). */
export function relativeDate(days: number): string {
    const whole = Number.isFinite(days) ? Math.trunc(days) : 0;

    if (whole === 0) {
        return 'today';
    }

    return whole > 0 ? `today+${whole}` : `today-${-whole}`;
}

/**
 * The query of the address that names a search (ADR-0078 item 2). What equals the default is left
 * out: all three kinds, the linkage "and", the first page and the default page size.
 */
export function searchQuery(state: SearchState): string {
    const parts: [string, string][] = [];
    const kinds = ALL_KINDS.filter((kind) => state.kinds.includes(kind));

    if (kinds.length !== ALL_KINDS.length) {
        parts.push(['kinds', kinds.join(',')]);
    }

    state.rows.forEach((row, index) => {
        parts.push([`c[${index}][a]`, row.a], [`c[${index}][o]`, row.o]);

        if (index > 0 && row.l !== 'and') {
            parts.push([`c[${index}][l]`, row.l]);
        }

        if (valueCount(row.o) !== 'none') {
            // A value left empty is not written: the row then lacks it and is refused.
            row.v
                .map((value) => String(value).trim())
                .filter((value) => value !== '')
                .forEach((value, position) => {
                    parts.push([`c[${index}][v][${position}]`, value]);
                });
        }

        if (row.r !== null && row.r !== '') {
            parts.push([`c[${index}][r]`, row.r]);
        }
    });

    if (state.page > 1) {
        parts.push(['page', String(state.page)]);
    }

    if (state.size !== DEFAULT_SIZE) {
        parts.push(['size', String(state.size)]);
    }

    return parts
        .map(
            ([key, value]) =>
                `${encodeURIComponent(key)}=${encodeURIComponent(value)}`,
        )
        .join('&');
}

/**
 * A row in words: its attribute, its operator and its values, each by its label (FR-SRC-016).
 * A value without a label, such as a record that no longer exists, is shown as it stands.
 */
export function rowSummary(
    row: SearchRow,
    criteria: readonly SearchCriterion[],
    choices: Readonly<Record<string, Choice[]>>,
    translate: (key: string) => string,
): string {
    const entry = criteria.find((candidate) => candidate.name === row.a);
    const set = entry?.choices == null ? [] : (choices[entry.choices] ?? []);
    const label = (value: string): string =>
        set.find((choice) => String(choice.value) === value)?.label ?? value;
    const values =
        valueCount(row.o) === 'none' ? [] : row.v.map((value) => label(value));
    const role =
        row.r === null
            ? []
            : [
                  (choices.role ?? []).find(
                      (choice) => String(choice.value) === row.r,
                  )?.label ?? row.r,
              ];

    return [
        entry?.label ?? row.a,
        translate(`criteria.operator.${row.o}`),
        [...values, ...role].join(', '),
    ]
        .filter((part) => part !== '')
        .join(' ');
}
