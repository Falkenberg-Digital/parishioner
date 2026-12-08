/** One notice as the inbox shows it, worded on the server in the reader's language (ADR-0096 item 4). */
export type NoticeEntry = {
    id: number;
    summary: string;
    lines: string[];
    read: boolean;
    at: string;
};

/** The notices of one booking; `title` is null when the reader may no longer read the booking (FR-NTF-023). */
export type NoticeGroup = {
    booking: number;
    title: string | null;
    notices: NoticeEntry[];
};

/** One release note (FR-NTF-026). */
export type ReleaseNoteEntry = {
    key: string;
    date: string;
    title: string;
    summary: string;
    new: boolean;
};
