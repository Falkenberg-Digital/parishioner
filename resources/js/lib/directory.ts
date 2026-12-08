// The directory's views as their addresses write them (ADR-0092). A typed name or function is
// never in an address: only the opaque key the server keeps it under (FR-DIR-034).

export type DirectoryState = {
    view: string;
    sort: string;
    descending: boolean;
    group: number | null;
    size: number;
    open: number[];
    page: number;
    /** The key of the kept narrowing, or null for none. */
    narrowing: string | null;
};

export type ContactRow = {
    businessPhone: string | null;
    privatePhone: string | null;
    businessMobile: string | null;
    privateMobile: string | null;
    emails: string[];
};

export type DirectoryRow = {
    id: number;
    number: number;
    name: string;
    given: string;
    family: string;
    abbreviation: string | null;
    colourTag: number | null;
    function: string | null;
    groups: string[];
    visibility: {
        listInternally: boolean;
        listPublicly: boolean;
        showOnWebsite: boolean;
    };
    archived: boolean;
    contact: ContactRow | null;
};

export const PHONES = [
    'businessPhone',
    'privatePhone',
    'businessMobile',
    'privateMobile',
] as const;

/** The address of a view; values that equal the defaults are left out, so that addresses stay short. */
export function directoryAddress(
    state: DirectoryState,
    base = '/people',
): string {
    const query = new URLSearchParams();
    if (state.view !== 'alphabetical') query.set('view', state.view);
    if (state.sort !== 'last_name') query.set('sort', state.sort);
    if (state.descending) query.set('desc', '1');
    if (state.group !== null) query.set('group', String(state.group));
    if (state.page > 1) query.set('page', String(state.page));
    if (state.size !== 50) query.set('size', String(state.size));
    if (state.open.length > 0)
        query.set('open', [...state.open].sort((a, b) => a - b).join(','));
    if (state.narrowing !== null) query.set('n', state.narrowing);
    const text = query.toString();

    return text === '' ? base : `${base}?${text}`;
}

/** A mail link to every address of a group, in the reader's own mail program (FR-DIR-020). */
export function groupMail(addresses: string[]): string {
    return `mailto:?bcc=${addresses.map(encodeURIComponent).join(',')}`;
}

/** The phone numbers of a contact that are set, in their fixed order, with their kind. */
export function phonesOf(
    contact: ContactRow | null,
): { kind: (typeof PHONES)[number]; number: string }[] {
    if (contact === null) return [];

    return PHONES.flatMap((kind) =>
        contact[kind] === null || contact[kind] === ''
            ? []
            : [{ kind, number: contact[kind] as string }],
    );
}

/** A `tel:` link without the spaces and separators a number is written with. */
export function telLink(number: string): string {
    return `tel:${number.replace(/[^0-9+]/g, '')}`;
}
