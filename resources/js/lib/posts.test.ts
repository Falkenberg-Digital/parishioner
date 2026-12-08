import { describe, expect, it } from 'vitest';
import {
    boundText,
    croppedSize,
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
    });

    it('reads percentages and cuts the size to what is left of the image', () => {
        expect(regionFromPercent(50, 0, 80, 100)).toEqual({
            x: 0.5,
            y: 0,
            width: 0.5,
            height: 1,
        });
        expect(regionFromPercent(Number.NaN, -10, 0, 200)).toEqual(WHOLE);
    });

    it('names the size in pixels the crop keeps', () => {
        expect(
            croppedSize({ x: 0.25, y: 0, width: 0.5, height: 1 }, 300, 100),
        ).toEqual({ width: 150, height: 100 });
    });
});
