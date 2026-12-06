import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './logo.fixture.svelte';
import shapes from './shapes.json';
import { logoParts, partClass, viewBox } from './shapes';

describe('logo', () => {
    it('is hidden from assistive technology unless it has a label', async () => {
        const { container } = render(Fixture);

        const decorative = container.querySelector('svg:not([role])');
        expect(decorative?.getAttribute('aria-hidden')).toBe('true');
        expect(screen.getByRole('img', { name: 'Parishioner' })).toBeTruthy();
        expect(screen.getByRole('img', { name: 'Parishioner, dark theme' }).getAttribute('aria-hidden')).toBeNull();
        await expectNoAxeViolations(container);
    });

    it('draws every face from shapes.json with its design token', () => {
        const { container } = render(Fixture);
        const logo = container.querySelector('svg');

        expect(logo?.getAttribute('viewBox')).toBe('0 0 276 276');
        const faces = [...(logo?.querySelectorAll('polygon, line') ?? [])];
        expect(faces).toHaveLength(shapes.polygons.length + shapes.lines.length);
        for (const face of faces) {
            expect(face.getAttribute('class')).toMatch(/\bstroke-logo-[a-z-]+\b/);
            expect(face.getAttribute('fill')).toBeNull();
            expect(face.getAttribute('stroke')).toBeNull();
        }
        expect(logo?.querySelectorAll('line.stroke-logo-cross')).toHaveLength(2);
        expect(logo?.querySelectorAll('polygon.fill-logo-opening')).toHaveLength(6);
    });

    it('uses every part, and only known parts', () => {
        const used = new Set([...shapes.polygons, ...shapes.lines].map((shape) => shape.part));

        expect([...used].sort()).toEqual([...logoParts].sort());
    });

    it('maps each part to its own token and refuses an unknown part', () => {
        expect(partClass('wall')).toBe('fill-logo-wall stroke-logo-wall');
        expect(partClass('wall-shade')).toBe('fill-logo-wall-shade stroke-logo-wall-shade');
        expect(partClass('roof')).toBe('fill-logo-roof stroke-logo-roof');
        expect(partClass('roof-shade')).toBe('fill-logo-roof-shade stroke-logo-roof-shade');
        expect(partClass('opening')).toBe('fill-logo-opening stroke-logo-opening');
        expect(partClass('cross')).toBe('fill-none stroke-logo-cross');
        expect(() => partClass('steeple')).toThrow("unknown logo part 'steeple'");
    });

    it('writes the viewBox and refuses one without four numbers', () => {
        expect(viewBox([0, 0, 276, 276])).toBe('0 0 276 276');
        expect(() => viewBox([0, 0, 276])).toThrow('four numbers');
    });
});
