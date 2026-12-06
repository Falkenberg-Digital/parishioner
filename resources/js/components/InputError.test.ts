import { render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import InputError from './InputError.svelte';

describe('InputError @NFR-A11Y-015', () => {
    it('announces an error as soon as it appears', () => {
        render(InputError, {
            props: { message: 'Enter a name of 1 to 100 characters.' },
        });

        expect(screen.getByRole('alert').textContent).toBe(
            'Enter a name of 1 to 100 characters.',
        );
    });

    it('takes no room without an error', () => {
        const { container } = render(InputError, { props: { message: '' } });

        expect(screen.queryByRole('alert')).toBeNull();
        expect(container.textContent?.trim()).toBe('');
    });
});
