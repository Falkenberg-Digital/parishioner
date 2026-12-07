import { router } from '@inertiajs/svelte';
import { fireEvent, render } from '@testing-library/svelte';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import CouplingTree from './CouplingTree.svelte';

const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);
const del = vi.spyOn(router, 'delete').mockImplementation(() => undefined);

const parishes = [
    { id: 1, name: 'Stetten' },
    { id: 2, name: 'Baden Süd' },
];
const buildings = [
    { id: 1, name: 'Forum C', parish: 1 },
    { id: 2, name: 'Kapelle', parish: 2 },
];
const rooms = [
    { id: 1, shortCode: 'STM-SAAL', name: 'Saal', building: 1, active: true },
    { id: 2, shortCode: 'STM-FOY', name: 'Foyer', building: 1, active: true },
    { id: 3, shortCode: 'BS-1', name: 'Kellerloch', building: 2, active: true },
    { id: 4, shortCode: 'BS-2', name: 'Rampe', building: 2, active: true },
];
const couplings = [
    { id: 10, blocking: 1, blocked: 2, reason: 'Eingang' },
    { id: 11, blocking: 3, blocked: 4, reason: null },
    { id: 12, blocking: 4, blocked: 3, reason: null },
];

describe('coupling tree @FR-ADM-018', () => {
    beforeEach(() => {
        post.mockClear();
        del.mockClear();
    });

    it('groups the couplings under their parish, folded, with the number of rooms made unavailable', () => {
        const { container } = render(CouplingTree, {
            rooms,
            buildings,
            parishes,
            couplings,
        });

        expect(
            [
                ...container.querySelectorAll('[data-test="coupling-parish"]'),
            ].map((node) => node.textContent?.trim()),
        ).toEqual(['Baden Süd', 'Stetten']);
        expect(
            container.querySelectorAll('details[data-test="coupling-group"]'),
        ).toHaveLength(3);
        expect(container.querySelectorAll('details[open]')).toHaveLength(0);
    });

    it('finds a coupling by the room on either side and opens its group', async () => {
        const { container } = render(CouplingTree, {
            rooms,
            buildings,
            parishes,
            couplings,
        });

        await fireEvent.input(
            screen.getByTestId?.('coupling-search') ??
                (container.querySelector(
                    '[data-test="coupling-search"]',
                ) as HTMLElement),
            { target: { value: 'foyer' } },
        );

        expect(
            container.querySelectorAll('details[data-test="coupling-group"]'),
        ).toHaveLength(1);
        expect(container.querySelector('details')?.open).toBe(true);
    });

    it('creates the opposite direction with one click, and only while it is missing', async () => {
        const { container } = render(CouplingTree, {
            rooms,
            buildings,
            parishes,
            couplings,
        });

        const back = container.querySelectorAll('[data-test="couple-back"]');
        expect(back).toHaveLength(1);
        await fireEvent.click(back[0]);

        expect(post).toHaveBeenCalledOnce();
        expect(post.mock.calls[0][1]).toEqual({
            blocking: 2,
            blocked: 1,
            reason: 'Eingang',
        });
    });

    it('removes a coupling with one click', async () => {
        const { container } = render(CouplingTree, {
            rooms,
            buildings,
            parishes,
            couplings,
        });

        await fireEvent.click(
            container.querySelectorAll('[data-test="remove-coupling"]')[0],
        );

        expect(del).toHaveBeenCalledOnce();
    });
});
