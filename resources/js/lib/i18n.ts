import { page } from '@inertiajs/svelte';

export type Messages = Record<string, string>;
export type Replacements = Record<string, string | number>;

/**
 * Replaces `:name` placeholders, Laravel style: `:name` keeps the value as given, `:Name`
 * capitalises its first letter and `:NAME` upper-cases it. Unknown placeholders stay as they are.
 */
export function replacePlaceholders(
    text: string,
    replacements: Replacements = {},
): string {
    return text.replace(/:([A-Za-z_][A-Za-z0-9_]*)/g, (match, name: string) => {
        const key = Object.keys(replacements).find(
            (candidate) => candidate.toLowerCase() === name.toLowerCase(),
        );

        if (key === undefined) {
            return match;
        }

        const value = String(replacements[key]);

        if (name === name.toUpperCase() && name !== name.toLowerCase()) {
            return value.toUpperCase();
        }

        if (
            name[0] === name[0].toUpperCase() &&
            name[0] !== name[0].toLowerCase()
        ) {
            return value.charAt(0).toUpperCase() + value.slice(1);
        }

        return value;
    });
}

/**
 * Picks the plural form for `count`, Laravel style: either `one|many`, or explicit ranges such
 * as `{0} none|{1} one|[2,*] many`.
 */
export function choosePlural(text: string, count: number): string {
    const segments = text.split('|');
    const ranged = /^\s*(\{(\d+)\}|\[(\d+),(\d+|\*)\])\s*/;

    for (const segment of segments) {
        const match = ranged.exec(segment);

        if (match === null) {
            continue;
        }

        const exact = match[2];
        const from = Number(match[3]);
        const to = match[4] === '*' ? Infinity : Number(match[4]);
        const hit =
            exact !== undefined
                ? count === Number(exact)
                : count >= from && count <= to;

        if (hit) {
            return segment.slice(match[0].length);
        }
    }

    const plain = segments.filter((segment) => !ranged.test(segment));

    if (plain.length === 0) {
        return segments[segments.length - 1].replace(ranged, '');
    }

    return count === 1 || plain.length === 1 ? plain[0] : plain[1];
}

/** The text of `key`, or the key itself when the catalogue lacks it (never an inherited property). */
function lookup(messages: Messages, key: string): string {
    return Object.hasOwn(messages, key) ? messages[key] : key;
}

/** Translates `key` from `messages`; a missing key renders as the key itself, never silently. */
export function translate(
    messages: Messages,
    key: string,
    replacements: Replacements = {},
): string {
    return replacePlaceholders(lookup(messages, key), replacements);
}

export function translateChoice(
    messages: Messages,
    key: string,
    count: number,
    replacements: Replacements = {},
): string {
    return replacePlaceholders(choosePlural(lookup(messages, key), count), {
        count,
        ...replacements,
    });
}

function messages(): Messages {
    return page.props.i18n.messages;
}

/** Translates a key of the current locale's catalogue (shared by the server on every page). */
export function t(key: string, replacements: Replacements = {}): string {
    return translate(messages(), key, replacements);
}

/** Translates a key with plural forms for `count`; `:count` is replaced too. */
export function tc(
    key: string,
    count: number,
    replacements: Replacements = {},
): string {
    return translateChoice(messages(), key, count, replacements);
}

/** The BCP 47 tag of the current locale, for `lang` attributes and Intl formatting. */
export function locale(): string {
    return page.props.i18n.locale;
}
