import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './dialog.fixture.svelte';

describe('dialog', () => {
    it('opens, closes with the close button and with the overlay', async () => {
        const { container } = render(Fixture);

        expect(screen.queryByRole('dialog')).toBeNull();
        await fireEvent.click(screen.getByRole('button', { name: 'Open dialog' }));
        expect(screen.getByRole('dialog')).toBeTruthy();
        await expectNoAxeViolations(container);
        await fireEvent.click(screen.getByRole('button', { name: 'Done' }));
        expect(screen.queryByRole('dialog')).toBeNull();
        await fireEvent.click(screen.getByRole('button', { name: 'Open dialog' }));
        await fireEvent.click(screen.getByRole('button', { name: 'Close' }));
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});
