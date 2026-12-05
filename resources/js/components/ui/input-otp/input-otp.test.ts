import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './input-otp.fixture.svelte';

describe('input-otp', () => {
    it('shows typed digits in the slots', async () => {
        const { container } = render(Fixture);

        const input = screen.getByLabelText('One-time code') as HTMLInputElement;
        await fireEvent.focus(input);
        await fireEvent.input(input, { target: { value: '123' } });
        expect(screen.getByText('Code: 123')).toBeTruthy();
        await fireEvent.blur(input);
        await expectNoAxeViolations(container);
    });
});
