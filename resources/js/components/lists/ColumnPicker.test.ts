import { fireEvent, render } from '@testing-library/svelte';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { keepable } from '@/lib/results';
import { expectNoAxeViolations } from '@/test/axe';
import ColumnPicker from './ColumnPicker.svelte';

const offered = [
    { name: 'start', label: 'Start' },
    { name: 'title', label: 'Title' },
    { name: 'rooms', label: 'Rooms' },
];

const onapply = vi.fn();

const dialog = () => document.querySelector('[role="dialog"]') as HTMLElement;

const all = (test: string) =>
    Array.from(document.querySelectorAll<HTMLElement>(`[data-test="${test}"]`));

const chosen = () =>
    all('chosen-attribute').map((field) => (field as HTMLSelectElement).value);

async function open(shown: string[], personal = false, max = 20) {
    const view = render(ColumnPicker, {
        props: { offered, shown, personal, max, onapply },
    });
    await fireEvent.click(
        view.container.querySelector('[data-test="choose-columns"]')!,
    );

    return view;
}

describe('ColumnPicker', () => {
    beforeEach(() => {
        onapply.mockClear();
    });

    it('@FR-LST-063 offers the columns of the result in one dialog and keeps the order the reader gives them', async () => {
        const { container } = await open(['title', 'start', 'gone']);

        // A column that is no longer offered is not carried over.
        expect(chosen()).toEqual(['title', 'start']);
        expect(
            container.querySelector('[data-test="columns-personal"]'),
        ).toBeNull();
        expect(
            container.querySelector('[data-test="reset-columns"]'),
        ).toBeNull();
        await expectNoAxeViolations(dialog());

        await fireEvent.click(all('add-chosen')[0]);
        expect(chosen()).toEqual(['title', 'start', 'rooms']);
        // With every column chosen there is none to add.
        expect((all('add-chosen')[0] as HTMLButtonElement).disabled).toBe(true);
        await fireEvent.click(all('chosen-up')[2]);
        await fireEvent.click(all('chosen-down')[0]);
        expect(chosen()).toEqual(['rooms', 'title', 'start']);
        await fireEvent.click(all('chosen-remove')[1]);
        expect(chosen()).toEqual(['rooms', 'start']);
        expect((all('chosen-up')[0] as HTMLButtonElement).disabled).toBe(true);
        expect((all('chosen-down')[1] as HTMLButtonElement).disabled).toBe(
            true,
        );

        await fireEvent.click(all('apply-columns')[0]);
        expect(onapply).toHaveBeenCalledExactlyOnceWith(['rooms', 'start']);
    });

    it('@FR-LST-063 keeps nothing that names a column twice or no column, and says why', async () => {
        await open(['title', 'start']);

        await fireEvent.change(all('chosen-attribute')[1], {
            target: { value: 'title' },
        });
        expect(all('columns-invalid')).toHaveLength(1);
        expect((all('apply-columns')[0] as HTMLButtonElement).disabled).toBe(
            true,
        );
        await fireEvent.click(all('chosen-remove')[1]);
        expect(all('columns-invalid')).toHaveLength(0);
        await fireEvent.click(all('chosen-remove')[0]);
        expect(all('columns-invalid')).toHaveLength(1);
        expect(onapply).not.toHaveBeenCalled();
    });

    it('@FR-LST-063 adds no column beyond the most a result may have', async () => {
        await open(['title', 'start'], false, 2);

        expect((all('add-chosen')[0] as HTMLButtonElement).disabled).toBe(true);
    });

    it('@FR-LST-063 says when the columns are the reader’s own and takes them back', async () => {
        const { container } = render(ColumnPicker, {
            props: {
                offered,
                shown: ['title'],
                personal: true,
                max: 20,
                onapply,
            },
        });

        expect(
            container.querySelector('[data-test="columns-personal"]'),
        ).not.toBeNull();
        await fireEvent.click(
            container.querySelector('[data-test="reset-columns"]')!,
        );
        expect(onapply).toHaveBeenCalledExactlyOnceWith(null);
    });
});

describe('keepable', () => {
    it('@FR-LST-063 holds for one to the most columns, none twice', () => {
        expect(keepable(['title'], 1)).toBe(true);
        expect(keepable(['title', 'start'], 2)).toBe(true);
        expect(keepable(['title', 'start'], 1)).toBe(false);
        expect(keepable([], 20)).toBe(false);
        expect(keepable(['title', 'start', 'title'], 20)).toBe(false);
    });
});
