export type DialogContext = {
    open: () => boolean;
    setOpen: (value: boolean) => void;
    /** Id of the title element, which names the open panel for assistive technology. */
    titleId: string;
};

export const DIALOG_CONTEXT = Symbol('dialog');
