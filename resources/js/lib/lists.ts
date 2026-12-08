// The list catalogue as its page narrows and folds it, and what the editor of a list sends
// (ADR-0079 items 7 and 10).
import type { ListLight } from '@/lib/lights';
import { valueCount } from '@/lib/search';
import type { SearchRow } from '@/lib/search';

/** A saved list as a row of the catalogue. */
export type CatalogueList = {
    id: number;
    name: string;
    description: string | null;
    kinds: string[];
    /** How many bookings the list returns now; null when its definition cannot be evaluated. */
    count: number | null;
    changed: number | null;
    owner: string | null;
    builtIn: boolean;
    visibility: string;
    hidden: boolean;
    archived: boolean;
    changeable: boolean;
    favourite: boolean;
    main: boolean;
    /** The reader's own traffic light on the list (FR-LST-071); null while they have none. */
    light: ListLight | null;
};

export type CatalogueGroup = {
    id: number;
    name: string;
    lists: CatalogueList[];
};

/**
 * The groups as the catalogue shows them (FR-LST-033, FR-LST-040): narrowed by a search term on
 * the name of a list or of its group, archived lists only when asked for and then last in their
 * group, and no group without a list.
 */
export function shownGroups(
    groups: readonly CatalogueGroup[],
    term: string,
    archived: boolean,
): CatalogueGroup[] {
    const wanted = term.trim().toLowerCase();

    return groups
        .map((group) => {
            const whole =
                wanted === '' || group.name.toLowerCase().includes(wanted);
            const lists = group.lists.filter(
                (list) =>
                    (archived || !list.archived) &&
                    (whole || list.name.toLowerCase().includes(wanted)),
            );

            return {
                ...group,
                lists: [
                    ...lists.filter((list) => !list.archived),
                    ...lists.filter((list) => list.archived),
                ],
            };
        })
        .filter((group) => group.lists.length > 0);
}

/** How many archived lists the reader may see. */
export function archivedCount(groups: readonly CatalogueGroup[]): number {
    return groups.reduce(
        (sum, group) =>
            sum + group.lists.filter((list) => list.archived).length,
        0,
    );
}

/** The ids with `id` among them or not. */
export function toggled(
    ids: readonly number[],
    id: number,
    included: boolean,
): number[] {
    const others = ids.filter((held) => held !== id);

    return included ? [...others, id] : others;
}

const COLLAPSED = 'lists.collapsed';

/** The groups the user folded in this browser session. */
export function collapsedGroups(
    storage: Pick<Storage, 'getItem'> | undefined,
): number[] {
    try {
        const stored: unknown = JSON.parse(storage?.getItem(COLLAPSED) ?? '[]');

        return Array.isArray(stored)
            ? stored.filter((id): id is number => Number.isInteger(id))
            : [];
    } catch {
        return [];
    }
}

export function rememberCollapsed(
    storage: Pick<Storage, 'setItem'> | undefined,
    ids: readonly number[],
): void {
    try {
        storage?.setItem(COLLAPSED, JSON.stringify(ids));
    } catch {
        // A browser that refuses the storage only forgets which groups were folded.
    }
}

/** What the editor of a list sends: the named fields of its form and the definition it edits. */
export type ListPayload = {
    name: string;
    description: string;
    group: number | null;
    visibility: string;
    owner: number | null;
    /** The print channel the list is filed under (FR-PUB-054). */
    print_channel: number | null;
    kinds: string[];
    rows: { a: string; o: string; l: string; v: string[]; r: string | null }[];
    columns: ShownColumn[];
    sort: SortRow[];
    /** The attribute bookings are coloured by, or `default`. */
    colour: string;
    translations: Record<string, string>;
};

/** A column of a list as its editor edits it: attribute, own heading and width, empty for none. */
export type ShownColumn = { a: string; label: string; width: string };

/** A sort criterion as the editor edits it: attribute and `asc` or `desc`. */
export type SortRow = { a: string; d: string };

/** An attribute a column or a sort criterion may name. */
export type OfferedColumn = { name: string; label: string; sortable: boolean };

/** The items with the one at `from` moved to `to`; a move out of the list changes nothing. */
export function moved<T>(items: readonly T[], from: number, to: number): T[] {
    const item = items[from];

    if (item === undefined || to < 0 || to >= items.length) {
        return [...items];
    }

    const rest = items.filter((_, index) => index !== from);

    return [...rest.slice(0, to), item, ...rest.slice(to)];
}

/** The first of the offered attributes that is not used yet, or the first of all. */
export function nextUnused(
    offered: readonly OfferedColumn[],
    used: readonly string[],
): string {
    return (
        offered.find((column) => !used.includes(column.name))?.name ??
        offered[0]?.name ??
        ''
    );
}

/**
 * The editor's form as one request (ADR-0079 item 10). A value left empty is not sent, and an
 * operator that takes no value sends none, as in the address of a search.
 */
export function listPayload(
    form: FormData,
    kinds: readonly string[],
    rows: readonly SearchRow[],
    columns: readonly ShownColumn[],
    sort: readonly SortRow[],
): ListPayload {
    const text = (name: string): string => {
        const value = form.get(name);

        return typeof value === 'string' ? value : '';
    };
    const number = (name: string): number | null =>
        text(name) === '' ? null : Number(text(name));
    const translations: Record<string, string> = {};

    form.forEach((value, key) => {
        const locale = /^translations\[([A-Za-z_-]+)\]$/.exec(key)?.[1];

        if (locale !== undefined && typeof value === 'string') {
            translations[locale] = value;
        }
    });

    return {
        name: text('name'),
        description: text('description'),
        group: number('group'),
        visibility: text('visibility'),
        owner: number('owner'),
        print_channel: number('print_channel'),
        kinds: [...kinds],
        rows: rows.map((row) => ({
            a: row.a,
            o: row.o,
            l: row.l,
            v:
                valueCount(row.o) === 'none'
                    ? []
                    : row.v
                          .map((value) => String(value).trim())
                          .filter((value) => value !== ''),
            r: row.r === '' ? null : row.r,
        })),
        columns: columns.map((column) => ({
            a: column.a,
            label: column.label.trim(),
            width: column.width,
        })),
        sort: sort.map((level) => ({ a: level.a, d: level.d })),
        colour: text('colour') === '' ? 'default' : text('colour'),
        translations,
    };
}
