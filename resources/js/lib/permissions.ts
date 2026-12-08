// The permissions of an account as the groups the accounts table shows (the keys are those of the
// PHP enum Permission). A key that is not listed here still shows, in a group of its own.

export const permissionGroups: { key: string; permissions: string[] }[] = [
    {
        key: 'bookings',
        permissions: [
            'bookings.create',
            'bookings.edit-own',
            'bookings.edit-all',
            'bookings.delete',
        ],
    },
    {
        key: 'approvals',
        permissions: ['rooms.approve', 'equipment.approve', 'rentals.release'],
    },
    {
        key: 'administration',
        permissions: ['resources.maintain', 'news.manage', 'tenant.administer'],
    },
    { key: 'people', permissions: ['people.maintain', 'people.contact-data'] },
];

export type Summary = { key: string; permissions: string[]; granted: string[] };

const known = permissionGroups.flatMap((group) => group.permissions);

/** True when every permission there is is granted. */
export function allGranted(granted: string[]): boolean {
    return known.every((permission) => granted.includes(permission));
}

/** The groups that hold at least one granted permission, with all their permissions and the granted ones. */
export function summarise(granted: string[]): Summary[] {
    const unknown = granted.filter((permission) => !known.includes(permission));
    const groups = [
        ...permissionGroups,
        ...(unknown.length > 0 ? [{ key: 'other', permissions: unknown }] : []),
    ];

    return groups
        .map((group) => ({
            ...group,
            granted: group.permissions.filter((permission) =>
                granted.includes(permission),
            ),
        }))
        .filter((group) => group.granted.length > 0);
}
