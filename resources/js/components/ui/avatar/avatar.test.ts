import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './avatar.fixture.svelte';

describe('avatar', () => {
    it('falls back to the initials', async () => {
        const { container } = render(Fixture);

        expect(screen.getByText('AM')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
