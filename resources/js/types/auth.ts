/** The signed-in account as every page receives it: the person's name and the account's username. */
export type User = {
    name: string;
    username: string;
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
