import { describe, expect, it } from 'vitest';
import {
    boundText,
    croppedSize,
    entryOf,
    freshKey,
    moved,
    videoAddress,
    regionBetween,
    regionFromPercent,
    WHOLE,
} from '@/lib/posts';
import type { Formatting } from '@/lib/format';

const format: Formatting = {
    locale: 'de-CH',
    timeZone: 'Europe/Zurich',
    dateOrder: 'dmy',
    weekStart: 1,
};

describe('the period of a post @FR-PUB-005 @FR-PUB-006', () => {
    it('shows a bound with its time only when one was given', () => {
        const at = Date.parse('2027-05-01T16:30:00Z') / 1000;
        expect(boundText({ at, time: false }, format)).toBe('01.05.2027');
        expect(boundText({ at, time: true }, format)).toContain('18:30');
    });
});

describe('the crop of an image @FR-PUB-003', () => {
    it('takes the region between two points from either corner', () => {
        expect(regionBetween({ x: 0.75, y: 0.5 }, { x: 0.25, y: 0 })).toEqual({
            x: 0.25,
            y: 0,
            width: 0.5,
            height: 0.5,
        });
    });

    it('keeps a dragged region inside the image and never empty', () => {
        const region = regionBetween({ x: -0.5, y: 0.3 }, { x: 1.5, y: 0.3 });
        expect(region.x).toBe(0);
        expect(region.width).toBe(1);
        expect(region.height).toBeGreaterThan(0);
        expect(regionBetween({ x: 1, y: 1 }, { x: 1.2, y: 1.3 })).toEqual({
            x: 0.99,
            y: 0.99,
            width: 0.01,
            height: 0.01,
        });
        expect(
            regionBetween({ x: 0, y: 0.2 }, { x: 1, y: 0.6 }).height,
        ).toBeCloseTo(0.4);
    });

    it('reads percentages and cuts the size to what is left of the image', () => {
        expect(regionFromPercent(50, 0, 80, 100)).toEqual({
            x: 0.5,
            y: 0,
            width: 0.5,
            height: 1,
        });
        expect(regionFromPercent(Number.NaN, -10, 0, 200)).toEqual(WHOLE);
        expect(regionFromPercent(10, 40, 20, 30)).toEqual({
            x: 0.1,
            y: 0.4,
            width: 0.2,
            height: 0.3,
        });
        expect(regionFromPercent(0, 70, 100, 50).height).toBeCloseTo(0.3);
        const corner = regionFromPercent(100, 100, 50, 50);
        expect([corner.x, corner.y]).toEqual([0.99, 0.99]);
        expect(corner.width).toBeCloseTo(0.01);
        expect(corner.height).toBeCloseTo(0.01);
    });

    it('names the size in pixels the crop keeps', () => {
        expect(
            croppedSize({ x: 0.25, y: 0, width: 0.5, height: 1 }, 300, 100),
        ).toEqual({ width: 150, height: 100 });
    });
});

describe('the blocks of a post in the form @FR-PUB-027 @FR-PUB-025', () => {
    it('moves a block one place up or down and leaves the ends alone', () => {
        expect(moved(['a', 'b', 'c'], 1, -1)).toEqual(['b', 'a', 'c']);
        expect(moved(['a', 'b', 'c'], 1, 1)).toEqual(['a', 'c', 'b']);
        expect(moved(['a', 'b', 'c'], 0, -1)).toEqual(['a', 'b', 'c']);
        expect(moved(['a', 'b', 'c'], 2, 1)).toEqual(['a', 'b', 'c']);
        expect(moved(['a', 'b'], 0, 1)).toEqual(['b', 'a']);
    });

    it('hands out a new, growing key each time', () => {
        const first = freshKey();
        expect(freshKey()).toBe(first + 1);
    });

    it('keeps a stored gallery in its order under keys of its own', () => {
        const entry = entryOf({
            id: 4,
            type: 'gallery',
            text: null,
            html: null,
            file: null,
            credit: null,
            placement: null,
            label: null,
            video: null,
            map: null,
            gallery: [
                {
                    file: 7,
                    url: '/posts/1/files/7',
                    credit: 'A',
                    width: 2,
                    height: 2,
                },
                {
                    file: 9,
                    url: '/posts/1/files/9',
                    credit: 'B',
                    width: 2,
                    height: 2,
                },
            ],
        });

        expect(
            entry.gallery.map((image) => [image.file, image.credit]),
        ).toEqual([
            [7, 'A'],
            [9, 'B'],
        ]);
        expect(
            new Set([entry.key, ...entry.gallery.map((image) => image.key)])
                .size,
        ).toBe(3);
    });

    it('links a video to its platform @FR-PUB-023', () => {
        expect(videoAddress({ platform: 'youtube', id: 'dQw4w9WgXcQ' })).toBe(
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        );
        expect(videoAddress({ platform: 'vimeo', id: '76979871' })).toBe(
            'https://vimeo.com/76979871',
        );
    });
});
