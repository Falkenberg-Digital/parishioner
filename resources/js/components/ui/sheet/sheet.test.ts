import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './sheet.fixture.svelte';

describe('sheet', () => {
    it.each(['left', 'right', 'top', 'bottom'] as const)('opens and closes from the %s', async (side) => {
        const { container } = render(Fixture, { props: { side } });

        await fireEvent.click(screen.getByRole('button', { name: 'Open sheet' }));
        expect(screen.getByRole('dialog')).toBeTruthy();
        await expectNoAxeViolations(container);
        await fireEvent.click(screen.getByRole('button', { name: 'Done' }));
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});
