/** The translations of one user-entered text by language (ADR-0060). */
export type Translations = Record<
    string,
    { text: string; current: boolean; source: 'person' | 'machine' }
>;

/** How many of the given languages have a translation. */
export function translated(
    translations: Translations,
    locales: string[],
): number {
    return locales.filter((locale) => translations[locale] !== undefined)
        .length;
}
