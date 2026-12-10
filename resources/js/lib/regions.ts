/**
 * The countries a tenant can choose, with their names in the reader's language (NFR-I18N-006).
 *
 * The list comes from the browser itself: every two-letter code is asked of `Intl.DisplayNames`,
 * and the codes without a name are left out. The saved region is always in the list, even when
 * the browser does not know it, so that the choice of the tenant stays visible.
 */
export type RegionChoice = {
    code: string;
    name: string;
};

const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

// The codes that name no country: the euro area, the United Nations and the like.
const EXCLUDED = ['EU', 'EZ', 'UN', 'QO', 'XA', 'XB', 'ZZ'];

/**
 * The countries the browser knows in `locale`, sorted by name, with `current` among them.
 */
export function regionChoices(locale: string, current: string): RegionChoice[] {
    const names = new Intl.DisplayNames([locale], {
        type: 'region',
        fallback: 'none',
    });
    const choices: RegionChoice[] = [];

    for (const first of LETTERS) {
        for (const second of LETTERS) {
            const code = first + second;
            if (EXCLUDED.includes(code)) {
                continue;
            }
            const name = names.of(code);
            if (name !== undefined) {
                choices.push({ code, name });
            }
        }
    }

    // The saved region stays in the list, even when the browser knows no name for it.
    const wanted = current.trim().toUpperCase();
    if (wanted !== '' && !choices.some((choice) => choice.code === wanted)) {
        choices.push({ code: wanted, name: wanted });
    }

    return choices.sort((left, right) =>
        left.name.localeCompare(right.name, locale),
    );
}
