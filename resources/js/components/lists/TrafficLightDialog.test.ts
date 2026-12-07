import { fireEvent, render } from '@testing-library/svelte';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import TrafficLightDialog from './TrafficLightDialog.svelte';

const defaults = [
    { from: 0, colour: 'green' as const, label: 'Nothing open' },
    { from: 1, colour: 'amber' as const, label: 'A few' },
    { from: 4, colour: 'red' as const, label: 'Many' },
];
const limits = { conditions: 5, label: 40, boundary: 999999 };

const onsave = vi.fn();
const onremove = vi.fn();

const dialog = () => document.querySelector('[role="dialog"]') as HTMLElement;

const all = <T extends HTMLElement = HTMLElement>(test: string) =>
    Array.from(document.querySelectorAll<T>(`[data-test="${test}"]`));

const one = (test: string) => all(test)[0];

const drafted = () =>
    all<HTMLInputElement>('light-from').map((field, position) => [
        field.value,
        all('light-colour')[position].querySelector<HTMLInputElement>(
            'input:checked',
        )?.dataset.colour,
        all<HTMLInputElement>('light-label')[position].value,
    ]);

function open(props: Record<string, unknown> = {}) {
    return render(TrafficLightDialog, {
        props: {
            open: true,
            name: 'Open requests',
            light: null,
            defaults,
            limits,
            onsave,
            onremove,
            ...props,
        },
    });
}

describe('TrafficLightDialog', () => {
    beforeEach(() => {
        onsave.mockClear();
        onremove.mockClear();
    });

    it('@FR-LST-073 @FR-LST-038 proposes the three default conditions for a new light and saves them as they stand', async () => {
        open();

        expect(dialog().textContent).toContain(
            'Traffic light for Open requests',
        );
        expect(drafted()).toEqual([
            ['0', 'green', 'Nothing open'],
            ['1', 'amber', 'A few'],
            ['4', 'red', 'Many'],
        ]);
        // A light that does not exist yet cannot be removed.
        expect(one('light-delete')).toBeUndefined();

        await fireEvent.submit(one('light-form'));
        expect(onsave).toHaveBeenCalledWith({
            conditions: defaults,
            hide_at_zero: false,
        });
        await expectNoAxeViolations(dialog());
    });

    it('@FR-LST-067 @FR-LST-068 @FR-LST-073 lets the reader change, remove and add conditions up to the limit', async () => {
        open();

        await fireEvent.click(all('light-remove-condition')[1]);
        await fireEvent.input(all('light-label')[0], {
            target: { value: 'Calm' },
        });
        await fireEvent.click(
            all('light-colour')[1].querySelector('[data-colour="hidden"]')!,
        );
        await fireEvent.click(one('light-add-condition'));
        // The new condition starts at the lowest boundary that is free and still needs its label.
        expect(drafted()).toEqual([
            ['0', 'green', 'Calm'],
            ['4', 'hidden', 'Many'],
            ['1', 'hidden', ''],
        ]);
        await fireEvent.input(all('light-from')[2], { target: { value: '9' } });
        await fireEvent.input(all('light-label')[2], {
            target: { value: 'Full' },
        });
        await fireEvent.click(one('light-add-condition'));
        await fireEvent.click(one('light-add-condition'));
        expect(all('light-condition')).toHaveLength(5);
        expect((one('light-add-condition') as HTMLButtonElement).disabled).toBe(
            true,
        );
        await fireEvent.click(all('light-remove-condition')[4]);
        await fireEvent.click(all('light-remove-condition')[3]);

        await fireEvent.submit(one('light-form'));
        expect(onsave).toHaveBeenCalledWith({
            conditions: [
                { from: 0, colour: 'green', label: 'Calm' },
                { from: 4, colour: 'hidden', label: 'Many' },
                { from: 9, colour: 'hidden', label: 'Full' },
            ],
            hide_at_zero: false,
        });
    });

    it('@FR-LST-074 @FR-LST-075 opens an existing light as it was kept, shows what was refused and offers to remove it', async () => {
        const changes = vi.fn();
        open({
            light: {
                conditions: [{ from: 0, colour: 'red', label: 'Look' }],
                hideAtZero: true,
                state: null,
            },
            errors: {
                conditions: 'No condition applies from 0 to 1 bookings.',
                'conditions.0': 'Enter a label of at most 40 characters.',
            },
            onOpenChange: changes,
        });

        expect(drafted()).toEqual([['0', 'red', 'Look']]);
        // The last condition cannot be removed.
        expect(
            (one('light-remove-condition') as HTMLButtonElement).disabled,
        ).toBe(true);
        expect(one('light-hide-at-zero').getAttribute('aria-checked')).toBe(
            'true',
        );
        expect(dialog().textContent).toContain(
            'No condition applies from 0 to 1 bookings.',
        );
        expect(one('light-condition').textContent).toContain(
            'Enter a label of at most 40 characters.',
        );

        await fireEvent.click(one('light-hide-at-zero'));
        await fireEvent.submit(one('light-form'));
        expect(onsave).toHaveBeenCalledWith({
            conditions: [{ from: 0, colour: 'red', label: 'Look' }],
            hide_at_zero: false,
        });

        await fireEvent.click(one('light-delete'));
        expect(onremove).toHaveBeenCalledOnce();

        await fireEvent.click(
            Array.from(dialog().querySelectorAll('button')).find(
                (button) => button.textContent?.trim() === 'Cancel',
            )!,
        );
        expect(changes).toHaveBeenCalledWith(false);
    });

    it('@FR-LST-038 previews the light of the draft for a number of bookings, following the draft as it is edited', async () => {
        open();

        const preview = () => one('light-preview').textContent ?? '';
        // The preview starts at one booking, which the second default condition covers.
        expect(preview()).toContain('A few');
        await fireEvent.input(one('light-preview-count'), {
            target: { value: '7' },
        });
        expect(preview()).toContain('Many');
        await fireEvent.input(all('light-label')[2], {
            target: { value: 'Plenty' },
        });
        expect(preview()).toContain('Plenty');
    });
});
