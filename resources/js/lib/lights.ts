// Traffic lights as the pages show them (ADR-0083): the reader's own light on a list, the
// condition that applies to the hit count, and what the dialog sends.
import { t } from '@/lib/i18n';

export type LightColour = 'green' | 'amber' | 'red' | 'hidden';

export const LIGHT_COLOURS: LightColour[] = ['green', 'amber', 'red', 'hidden'];

export type LightCondition = {
    from: number;
    colour: LightColour;
    label: string;
};

/** The condition that applies to the hit count of the list now. */
export type LightState = {
    count: number;
    colour: LightColour;
    label: string;
    from: number;
    /** The last count the condition applies to; null when it has no upper end. */
    until: number | null;
    /** False while the light hides because the list finds nothing. */
    shown: boolean;
};

export type ListLight = {
    conditions: LightCondition[];
    hideAtZero: boolean;
    /** Null while the list has no hit count. */
    state: LightState | null;
};

/** One light of the bar in the header; a list the account may no longer see has no state. */
export type BarLight =
    | ({ list: number; name: string; available: true } & LightState)
    | { list: number; name: null; available: false };

export type LightLimits = {
    conditions: number;
    label: number;
    boundary: number;
};

/** The status tone of a colour (guardrail U3); a hidden condition has none. */
export function lightTone(
    colour: LightColour,
): 'success' | 'warning' | 'danger' | null {
    return (
        {
            green: 'success',
            amber: 'warning',
            red: 'danger',
            hidden: null,
        } as const
    )[colour];
}

/** Why the condition applies, in words (FR-LST-068 criterion 3). */
export function lightReason(state: Pick<LightState, 'from' | 'until'>): string {
    if (state.until === null) {
        return t('lists.light.why.open', { from: state.from });
    }

    return state.until === state.from
        ? t('lists.light.why.exact', { from: state.from })
        : t('lists.light.why.between', {
              from: state.from,
              until: state.until,
          });
}

/** The lowest boundary no condition of the draft uses yet, for a condition that is added. */
export function nextBoundary(
    conditions: readonly Pick<LightCondition, 'from'>[],
): number {
    const used = conditions.map((condition) => Number(condition.from));
    let free = 0;

    while (used.includes(free)) {
        free += 1;
    }

    return free;
}

/**
 * The condition of a draft that applies to a number of bookings, the way the page will show it:
 * the one with the highest boundary the count has reached, and null while none has. The boundaries
 * of a draft may be unfinished, so conditions with a boundary that is not a number are left out.
 */
export function lightAt(
    conditions: readonly LightCondition[],
    count: number,
): LightState | null {
    const usable = conditions
        .filter((condition) => Number.isFinite(Number(condition.from)))
        .map((condition) => ({ ...condition, from: Number(condition.from) }))
        .sort((a, b) => a.from - b.from);
    const index = usable.findLastIndex((condition) => condition.from <= count);

    if (index === -1) {
        return null;
    }

    const next = usable
        .slice(index + 1)
        .find((later) => later.from > usable[index].from);

    return {
        count,
        colour: usable[index].colour,
        label: usable[index].label,
        from: usable[index].from,
        until: next === undefined ? null : next.from - 1,
        shown: true,
    };
}
