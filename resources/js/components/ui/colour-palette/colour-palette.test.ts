import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './colour-palette.fixture.svelte';

function posted(container: HTMLElement): string {
    return new FormData(container.querySelector('form') as HTMLFormElement).get('colour') as string;
}

describe('colour palette @NFR-A11Y-002', () => {
    it('posts nothing for no colour and the chosen swatch as #rrggbb', async () => {
        const { container } = render(Fixture);

        expect(posted(container)).toBe('');
        await fireEvent.click(container.querySelector('[data-colour="#3978d0"]') as HTMLElement); // token-literal-ok

        await waitFor(() => expect(posted(container)).toBe('#3978d0')); // token-literal-ok
        expect(container.querySelector('[data-test="colour-chosen"]')?.textContent).toContain('#3978d0'); // token-literal-ok
        await fireEvent.click(container.querySelector('[data-colour=""]') as HTMLElement);
        await waitFor(() => expect(posted(container)).toBe(''));
        expect(container.querySelector('[data-test="colour-chosen"]')).toBeNull();
    });

    it('names every swatch and offers a stored colour that is not in the panel', async () => {
        const { container } = render(Fixture, { stored: '#336699' }); // token-literal-ok

        expect(screen.getByRole('radiogroup', { name: 'Colour' })).toBeTruthy();
        expect((container.querySelector('[data-colour="#336699"]') as HTMLInputElement).checked).toBe(true); // token-literal-ok
        expect(posted(container)).toBe('#336699'); // token-literal-ok
        const unnamed = [...container.querySelectorAll('input[type="radio"]')].filter((radio) => !radio.getAttribute('aria-label'));
        expect(unnamed).toEqual([]);
        await expectNoAxeViolations(container);
    });
});
