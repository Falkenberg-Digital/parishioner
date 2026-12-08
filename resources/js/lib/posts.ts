import { formatDate, formatDateTime } from '@/lib/format';
import type { Formatting } from '@/lib/format';

/** A bound of a publication period: its instant in Unix seconds and whether a time of day was given (ADR-0099 item 2). */
export type PostBound = { at: number; time: boolean };

/** A post as the editorial views list it (FR-PUB-015 criterion 3, FR-PUB-032 criterion 3). */
export type PostRow = {
    id: number;
    title: string;
    lead: string;
    status: 'draft' | 'finished' | 'archived';
    state: 'draft' | 'scheduled' | 'published' | 'archived';
    start: PostBound;
    end: PostBound | null;
    endsAt: number;
    fixedPosition: number | null;
    areas: string[];
    image: { url: string; width: number; height: number } | null;
};

/** A region of an image as fractions of its width and height, from its top left corner (ADR-0099 item 8). */
export type Region = { x: number; y: number; width: number; height: number };

export const WHOLE: Region = { x: 0, y: 0, width: 1, height: 1 };

/** A bound as the editor gave it: the date alone, or the date with its time. */
export function boundText(bound: PostBound, format: Formatting): string {
    return bound.time
        ? formatDateTime(bound.at, format)
        : formatDate(bound.at, format);
}

const clamp = (value: number): number => Math.min(1, Math.max(0, value));

/** The region between two points given as fractions, whichever corner the drag started from; never empty. */
export function regionBetween(
    a: { x: number; y: number },
    b: { x: number; y: number },
): Region {
    const left = clamp(Math.min(a.x, b.x));
    const top = clamp(Math.min(a.y, b.y));
    const right = clamp(Math.max(a.x, b.x));
    const bottom = clamp(Math.max(a.y, b.y));
    const minimum = 0.01;

    return {
        x: Math.min(left, 1 - minimum),
        y: Math.min(top, 1 - minimum),
        width: Math.max(minimum, right - left),
        height: Math.max(minimum, bottom - top),
    };
}

/**
 * The region from four percentages typed by the editor: each is kept between 0 and 100, and the
 * width and height are cut to what is left of the image after the left and top edges.
 */
export function regionFromPercent(
    left: number,
    top: number,
    width: number,
    height: number,
): Region {
    const percent = (value: number): number =>
        Number.isFinite(value) ? clamp(value / 100) : 0;
    const x = Math.min(percent(left), 0.99);
    const y = Math.min(percent(top), 0.99);

    return {
        x,
        y,
        width: Math.max(0.01, Math.min(percent(width) || 1, 1 - x)),
        height: Math.max(0.01, Math.min(percent(height) || 1, 1 - y)),
    };
}

/** The size in pixels the region keeps of an image of this size. */
export function croppedSize(
    region: Region,
    width: number,
    height: number,
): { width: number; height: number } {
    return {
        width: Math.max(1, Math.round(region.width * width)),
        height: Math.max(1, Math.round(region.height * height)),
    };
}
