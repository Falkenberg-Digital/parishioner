/** The signed-in account as every page receives it: the person's name and the account's username. */
export type User = {
    name: string;
    username: string;
    /** The permission keys the account holds somewhere, for the interface to offer (NFR-SEC-015). */
    permissions: string[];
    avatar?: string;
};

export type Auth = {
    user: User;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
