import { render, screen } from '@testing-library/svelte';
import { toast } from 'svelte-sonner';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './sonner.fixture.svelte';

describe('sonner', () => {
    it('shows a toast', async () => {
        const { container } = render(Fixture);

        toast.success('Saved');
        expect(await screen.findByText('Saved')).toBeTruthy();
        // svelte-sonner renders each toast as <li role="status"> inside its <ol>.
        await expectNoAxeViolations(container, ['aria-allowed-role', 'list']);
    });
});
