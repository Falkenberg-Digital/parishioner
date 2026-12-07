import { describe, expect, it } from 'vitest';
import { siblingSteps, tree, visible, wholeListSteps } from './ordering';

const a = { id: 1, active: true };
const b = { id: 2, active: false };
const c = { id: 3, active: true };
const d = { id: 4, active: false };
const e = { id: 5, active: true };
const entries = [a, b, c, d, e];

describe('ordering @FR-ADM-021 @NFR-A11Y-006', () => {
    it('hides deactivated entries unless asked for', () => {
        expect(visible(entries, false)).toEqual([a, c, e]);
    });

    it('lists deactivated entries last when asked for', () => {
        expect(visible(entries, true)).toEqual([a, c, e, b, d]);
    });

    it('keeps the order within the active and within the deactivated entries', () => {
        expect(visible([d, c, b, a], true)).toEqual([c, a, d, b]);
    });

    it('shows nothing for an empty list', () => {
        expect(visible([], true)).toEqual([]);
    });

    it('does not change the list it is given', () => {
        const copy = [...entries];
        visible(entries, true);
        expect(entries).toEqual(copy);
    });

    it('counts a step over a hidden entry as two places of the whole list', () => {
        expect(wholeListSteps(entries, a, 1, false)).toBe(2);
    });

    it('counts a step back over a hidden entry as two places up', () => {
        expect(wholeListSteps(entries, c, -1, false)).toBe(-2);
    });

    it('counts a step over two hidden entries', () => {
        expect(wholeListSteps(entries, c, 1, false)).toBe(2);
    });

    it('counts places one for one when nothing is hidden', () => {
        expect(wholeListSteps([a, c, e], a, 2, false)).toBe(2);
    });

    it('counts places of the shown order when deactivated entries are shown', () => {
        expect(wholeListSteps(entries, e, 1, true)).toBe(-3);
    });

    it('moves several places at once', () => {
        expect(wholeListSteps(entries, a, 2, false)).toBe(4);
    });

    it('does not move past the first or the last entry', () => {
        expect(wholeListSteps(entries, a, -1, false)).toBe(0);
        expect(wholeListSteps(entries, e, 1, false)).toBe(0);
    });

    it('does not move a step of zero', () => {
        expect(wholeListSteps(entries, c, 0, true)).toBe(0);
    });

    it('moves a deactivated entry among the deactivated ones', () => {
        expect(wholeListSteps(entries, b, 1, true)).toBe(2);
    });
});

describe('area tree @FR-ADM-021 @NFR-A11Y-006', () => {
    const p0 = { id: 1, active: true, parentId: null };
    const other = { id: 2, active: true, parentId: null };
    const p01 = { id: 3, active: true, parentId: 1 };
    const p02 = { id: 4, active: true, parentId: 1 };
    // The whole list as the server keeps it: branches are mixed.
    const areas = [p0, other, p01, p02];

    it('puts areas with an area above them below it', () => {
        const branches = tree(areas, false);

        expect(branches.top).toEqual([p0, other]);
        expect(branches.below(p0)).toEqual([p01, p02]);
        expect(branches.below(other)).toEqual([]);
    });

    it('shows an area at the top when the area above it is hidden', () => {
        const off = { ...p0, active: false };
        const lone = { ...p01, parentId: 1 };

        expect(tree([off, other, lone], false).top).toEqual([other, lone]);
    });

    it('moves a sub-area past its sibling only, by their distance in the whole list', () => {
        expect(siblingSteps(areas, p02, -1, false)).toBe(-1);
        expect(siblingSteps(areas, p01, 1, false)).toBe(1);
    });

    it('never moves a sub-area above its area or out of its branch', () => {
        expect(siblingSteps(areas, p01, -1, false)).toBe(0);
        expect(siblingSteps(areas, p02, 1, false)).toBe(0);
    });

    it('moves an area past the next area at the top, over the sub-areas between', () => {
        expect(siblingSteps(areas, p0, 1, false)).toBe(1);
        expect(siblingSteps(areas, other, -1, false)).toBe(-1);
    });
});
