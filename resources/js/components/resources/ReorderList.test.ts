import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it, vi } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './reorder-list.fixture.svelte';

describe('ReorderList @NFR-A11Y-006', () => {
    it('gives every row a labelled handle and passes the axe check', async () => {
        const { container } = render(Fixture, { props: { onmove: vi.fn() } });

        const handles = screen.getAllByRole('button');
        expect(handles.map((h) => h.getAttribute('aria-label'))).toEqual([
            'Reorder Organist: drag, or press arrow up or down',
            'Reorder Altar server: drag, or press arrow up or down',
            'Reorder Childcare person: drag, or press arrow up or down',
        ]);
        await expectNoAxeViolations(container);
    });

    it('moves a row one place with the arrow keys on its handle', async () => {
        const onmove = vi.fn().mockResolvedValue(undefined);
        render(Fixture, { props: { onmove } });

        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Altar server/ }),
            {
                key: 'ArrowDown',
            },
        );
        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Childcare person/ }),
            {
                key: 'ArrowUp',
            },
        );

        expect(
            onmove.mock.calls.map(([item, steps]) => [item.name, steps]),
        ).toEqual([
            ['Altar server', 1],
            ['Childcare person', -1],
        ]);
    });

    it('does not move the first row up or the last row down', async () => {
        const onmove = vi.fn().mockResolvedValue(undefined);
        render(Fixture, { props: { onmove } });

        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Organist/ }),
            {
                key: 'ArrowUp',
            },
        );
        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Childcare person/ }),
            {
                key: 'ArrowDown',
            },
        );
        await fireEvent.keyDown(
            screen.getByRole('button', { name: /Reorder Organist/ }),
            {
                key: 'Enter',
            },
        );

        expect(onmove).not.toHaveBeenCalled();
    });
});

describe('ReorderList dragging @NFR-A11Y-006', () => {
    // jsdom has no layout: three rows of 50 px stacked at 0, 50 and 100.
    function layOut(container: HTMLElement): HTMLElement[] {
        const rows = [...container.querySelectorAll<HTMLElement>('li')];
        rows.forEach((row, index) => {
            const top = index * 50;
            row.getBoundingClientRect = () =>
                ({
                    top,
                    bottom: top + 50,
                    height: 50,
                    left: 0,
                    right: 100,
                    width: 100,
                    x: 0,
                    y: top,
                }) as DOMRect;
        });
        container
            .querySelectorAll<HTMLElement>('[data-handle]')
            .forEach((handle) => {
                handle.setPointerCapture = vi.fn();
            });

        return rows;
    }

    it('lifts the row, makes room for it and saves the new place on release', async () => {
        vi.useFakeTimers();
        const onmove = vi.fn().mockResolvedValue(undefined);
        const { container } = render(Fixture, { props: { onmove } });
        const rows = layOut(container);
        const handle = screen.getByRole('button', { name: /Reorder Organist/ });

        await fireEvent.pointerDown(handle, {
            button: 0,
            clientY: 25,
            pointerId: 1,
        });
        expect(rows[0].dataset.lifted).toBe('true');
        expect(rows[1].dataset.sliding).toBe('true');

        await fireEvent.pointerMove(handle, { clientY: 125, pointerId: 1 });
        expect(rows[0].style.transform).toBe('translateY(100px)');
        expect(rows[1].style.transform).toBe('translateY(-50px)');
        expect(rows[2].style.transform).toBe('translateY(-50px)');

        await fireEvent.pointerUp(handle, { pointerId: 1 });
        expect(rows[0].dataset.settling).toBe('true');
        await vi.advanceTimersByTimeAsync(200);

        expect(onmove).toHaveBeenCalledTimes(1);
        expect([onmove.mock.calls[0][0].name, onmove.mock.calls[0][1]]).toEqual(
            ['Organist', 2],
        );
        expect(rows[0].dataset.lifted).toBeUndefined();
        vi.useRealTimers();
    });

    it('moves a row up and keeps it inside the list', async () => {
        vi.useFakeTimers();
        const onmove = vi.fn().mockResolvedValue(undefined);
        const { container } = render(Fixture, { props: { onmove } });
        const rows = layOut(container);
        const handle = screen.getByRole('button', {
            name: /Reorder Childcare person/,
        });

        await fireEvent.pointerDown(handle, {
            button: 0,
            clientY: 125,
            pointerId: 1,
        });
        await fireEvent.pointerMove(handle, { clientY: -300, pointerId: 1 });
        expect(rows[2].style.transform).toBe('translateY(-100px)');
        expect(rows[0].style.transform).toBe('translateY(50px)');
        await fireEvent.pointerUp(handle, { pointerId: 1 });
        await vi.advanceTimersByTimeAsync(200);

        expect([onmove.mock.calls[0][0].name, onmove.mock.calls[0][1]]).toEqual(
            ['Childcare person', -2],
        );
        vi.useRealTimers();
    });

    it('saves nothing when a row is dropped where it was, or pressed with another button', async () => {
        vi.useFakeTimers();
        const onmove = vi.fn().mockResolvedValue(undefined);
        const { container } = render(Fixture, { props: { onmove } });
        layOut(container);
        const handle = screen.getByRole('button', {
            name: /Reorder Altar server/,
        });

        await fireEvent.pointerDown(handle, {
            button: 2,
            clientY: 75,
            pointerId: 1,
        });
        await fireEvent.pointerMove(handle, { clientY: 200, pointerId: 1 });
        await fireEvent.pointerUp(handle, { pointerId: 1 });
        await fireEvent.pointerDown(handle, {
            button: 0,
            clientY: 75,
            pointerId: 1,
        });
        await fireEvent.pointerMove(handle, { clientY: 80, pointerId: 1 });
        await fireEvent.pointerCancel(handle, { pointerId: 1 });
        await vi.advanceTimersByTimeAsync(200);

        expect(onmove).not.toHaveBeenCalled();
        vi.useRealTimers();
    });
});
