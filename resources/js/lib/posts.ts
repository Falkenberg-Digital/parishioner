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

/** The type of a content block (FR-PUB-019, ADR-0099 item 9). */
export type BlockType =
    | 'paragraph'
    | 'image'
    | 'file'
    | 'video'
    | 'map'
    | 'gallery'
    | 'raw_html';

/** A stored file of a block as the server describes it. */
export type BlockFile = {
    id: number;
    name: string;
    bytes: number;
    url: string;
    width: number | null;
    height: number | null;
};

/** A stored content block as the post's view and form receive it. */
export type StoredBlock = {
    id: number;
    type: BlockType;
    text: string | null;
    html: string | null;
    file: BlockFile | null;
    credit: string | null;
    placement: 'large' | 'inline' | null;
    label: string | null;
    video: { platform: string; id: string } | null;
    map: { address: string; latitude: number; longitude: number } | null;
    gallery: {
        file: number;
        url: string;
        credit: string;
        width: number | null;
        height: number | null;
    }[];
};

/** One image of a gallery in the form: a stored file or a new upload, under a key that never changes. */
export type GalleryEntry = {
    key: number;
    file: number | null;
    url: string | null;
    credit: string;
};

/** A block in the form, under a key that stays while it moves (FR-PUB-027). */
export type BlockEntry = {
    key: number;
    type: BlockType;
    stored: StoredBlock | null;
    gallery: GalleryEntry[];
};

let nextKey = 0;

/** A key for a block or gallery image of the form, unique on the page. */
export function freshKey(): number {
    nextKey += 1;

    return nextKey;
}

/** The form's entry of a stored block. */
export function entryOf(block: StoredBlock): BlockEntry {
    return {
        key: freshKey(),
        type: block.type,
        stored: block,
        gallery: block.gallery.map((image) => ({
            key: freshKey(),
            file: image.file,
            url: image.url,
            credit: image.credit,
        })),
    };
}

/** The list with the item at `index` (one of the list) moved one place up (-1) or down (+1); unchanged at either end. */
export function moved<T>(list: T[], index: number, step: -1 | 1): T[] {
    const target = index + step;
    if (target < 0 || target >= list.length) {
        return list;
    }
    const copy = [...list];
    [copy[index], copy[target]] = [copy[target], copy[index]];

    return copy;
}

/** The address of a video on its platform. */
export function videoAddress(video: { platform: string; id: string }): string {
    return video.platform === 'vimeo'
        ? `https://vimeo.com/${encodeURIComponent(video.id)}`
        : `https://www.youtube.com/watch?v=${encodeURIComponent(video.id)}`;
}
