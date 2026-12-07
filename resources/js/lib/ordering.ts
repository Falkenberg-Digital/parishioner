// The order of a list whose deactivated entries may be hidden (ADR-0066, ADR-0068).

type Entry = { id: number; active: boolean };

/** The entries as shown: active ones in their order, deactivated ones last, and only when asked for. */
export function visible<E extends Entry>(
    entries: E[],
    showDeactivated: boolean,
): E[] {
    return [
        ...entries.filter((entry) => entry.active),
        ...(showDeactivated ? entries.filter((entry) => !entry.active) : []),
    ];
}

/**
 * Turns a move of `steps` places in the list as shown into a move in the whole list, which is what the
 * server counts. Returns 0 when the move leaves the list.
 */
export function wholeListSteps<E extends Entry>(
    entries: E[],
    entry: E,
    steps: number,
    showDeactivated: boolean,
): number {
    const shown = visible(entries, showDeactivated);
    const target = shown[shown.indexOf(entry) + steps];
    if (target === undefined) {
        return 0;
    }

    return entries.indexOf(target) - entries.indexOf(entry);
}

type Child = Entry & { parentId: number | null };

/** The areas shown at the top, and those shown below an area that is shown, in the order of the whole list. */
export function tree<E extends Child>(
    entries: E[],
    showDeactivated: boolean,
): { top: E[]; below: (parent: E) => E[] } {
    const shown = visible(entries, showDeactivated);
    const ids = new Set(shown.map((entry) => entry.id));

    return {
        top: shown.filter(
            (entry) => entry.parentId === null || !ids.has(entry.parentId),
        ),
        below: (parent) =>
            shown.filter((entry) => entry.parentId === parent.id),
    };
}

/**
 * Turns a move of `steps` places among the siblings as shown (the areas with the same area above)
 * into a move in the whole list, which is what the server counts. Swapping past areas of other
 * branches leaves the order inside every branch as it was. Returns 0 when the move leaves the siblings.
 */
export function siblingSteps<E extends Child>(
    entries: E[],
    entry: E,
    steps: number,
    showDeactivated: boolean,
): number {
    const { top, below } = tree(entries, showDeactivated);
    const parent = entries.find((other) => other.id === entry.parentId);
    const siblings =
        parent === undefined ||
        !visible(entries, showDeactivated).includes(parent)
            ? top
            : below(parent);
    const target = siblings[siblings.indexOf(entry) + steps];
    if (target === undefined) {
        return 0;
    }

    return entries.indexOf(target) - entries.indexOf(entry);
}
