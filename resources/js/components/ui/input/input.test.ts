import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './input.fixture.svelte';

describe('input', () => {
    it('binds its value', async () => {
        const { container } = render(Fixture);

        await fireEvent.input(screen.getByLabelText('Name'), { target: { value: 'Anna' } });
        expect(screen.getByText('Typed: Anna')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
