import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './label.fixture.svelte';

describe('label', () => {
    it('labels its field', async () => {
        const { container } = render(Fixture);

        expect(screen.getByLabelText('Field label')).toBeTruthy();
        await expectNoAxeViolations(container);
    });
});
