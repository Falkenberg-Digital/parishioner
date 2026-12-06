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
