/** A permission of an account as the administration page edits it (ADR-0034 item 4). */
export type EditableGrant = {
    key: string;
    scope: 'none' | 'all' | 'parishes';
    parishes: number[];
};

/** The grants of an account as the server sends them: every permission, granted or not. */
export type ServerGrant = { key: string; granted: boolean; parishes: number[] };

export function editable(grants: readonly ServerGrant[]): EditableGrant[] {
    return grants.map((grant) => ({
        key: grant.key,
        scope: scopeOf(grant),
        parishes: [...grant.parishes],
    }));
}

function scopeOf(grant: ServerGrant): EditableGrant['scope'] {
    if (!grant.granted) {
        return 'none';
    }

    return grant.parishes.length === 0 ? 'all' : 'parishes';
}

/**
 * What the server stores: a grant for the whole tenant has no parishes; a grant limited to parishes
 * with none chosen grants nothing.
 */
export function payload(
    grants: readonly EditableGrant[],
): { permission: string; parishes: number[] }[] {
    return grants
        .filter(
            (grant) =>
                grant.scope === 'all' ||
                (grant.scope === 'parishes' && grant.parishes.length > 0),
        )
        .map((grant) => ({
            permission: grant.key,
            parishes: grant.scope === 'all' ? [] : [...grant.parishes],
        }));
}

/** Adds or removes a parish from a grant limited to parishes. */
export function toggleParish(
    grant: EditableGrant,
    parish: number,
    on: boolean,
): void {
    grant.parishes = on
        ? [...new Set([...grant.parishes, parish])].sort((a, b) => a - b)
        : grant.parishes.filter((id) => id !== parish);
}

/** A parish as the grant form shows it, with its region if any (ADR-0039). */
export type ParishChoice = {
    id: number;
    name: string;
    active: boolean;
    region: number | null;
};

/**
 * The parishes a grant offers: the active ones, and a deactivated one only while the grant names it
 * (ADR-0039 item 6).
 */
export function offered(
    parishes: readonly ParishChoice[],
    grant: EditableGrant,
): ParishChoice[] {
    return parishes.filter(
        (parish) => parish.active || grant.parishes.includes(parish.id),
    );
}

/** Choosing a region chooses its active parishes; nothing remembers the region (ADR-0039 item 3). */
export function chooseRegion(
    grant: EditableGrant,
    parishes: readonly ParishChoice[],
    region: number,
): void {
    for (const parish of parishes) {
        if (parish.region === region && parish.active) {
            toggleParish(grant, parish.id, true);
        }
    }
}
