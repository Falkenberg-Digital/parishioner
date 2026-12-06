import type { TenantIdentity } from '@/types';

/**
 * The parishes the signed-in user works in, as one line (ADR-0041 item 2): the given text for every
 * parish, the listed parishes joined as the locale joins a list, or nothing without a grant.
 */
export function parishReach(
    tenant: TenantIdentity,
    locale: string,
    allParishes: string,
): string {
    if (tenant.allParishes) {
        return allParishes;
    }

    // A long conjunction is the default: "Wettingen, Baden and Ennetbaden".
    return new Intl.ListFormat(locale).format(tenant.parishes);
}
