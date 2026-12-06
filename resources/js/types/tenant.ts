/**
 * The tenant the signed-in user works in and the parishes their grants reach (ADR-0041 item 2):
 * every parish when a grant covers the whole tenant, otherwise the parishes listed by name.
 */
export type TenantIdentity = {
    name: string;
    allParishes: boolean;
    parishes: string[];
};
