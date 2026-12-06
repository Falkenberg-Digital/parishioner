import { page, router } from '@inertiajs/svelte';
import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import SessionWarning from './SessionWarning.svelte';

const props = page.props as Record<string, unknown>;
const now = 1_796_630_400;

describe('SessionWarning @NFR-A11Y-014', () => {
    beforeEach(() => {
        vi.useFakeTimers({
            now: now * 1000,
            toFake: ['setInterval', 'clearInterval', 'Date'],
        });
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
        delete props.session;
    });

    it('stays silent without a signed-in session and before the last five minutes', async () => {
        render(SessionWarning);
        expect(screen.queryByRole('dialog')).toBeNull();
        cleanupSession();

        props.session = {
            now,
            idleEndsAt: now + 301,
            lifetimeEndsAt: now + 9_999,
        };
        render(SessionWarning);
        expect(screen.queryByRole('dialog')).toBeNull();
        await act(() => vi.advanceTimersByTime(1_000));
        expect(screen.getByRole('dialog').textContent).toContain('5:00');
    });

    it('extends an idle session and keeps the page', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        props.session = {
            now,
            idleEndsAt: now + 125,
            lifetimeEndsAt: now + 9_999,
        };
        const { container } = render(SessionWarning);

        expect(screen.getByRole('dialog').textContent).toContain('2:05');
        await expectNoAxeViolations(container.ownerDocument.body);
        await fireEvent.click(
            screen.getByRole('button', { name: 'Stay signed in' }),
        );

        expect(reload).toHaveBeenCalledWith({ only: ['session'] });
    });

    it('says that the lifetime cannot be extended and can be closed', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        props.session = {
            now,
            idleEndsAt: now + 9_999,
            lifetimeEndsAt: now + 60,
        };
        render(SessionWarning);

        expect(screen.getByRole('dialog').textContent).toContain(
            'cannot be extended',
        );
        expect(
            screen.queryByRole('button', { name: 'Stay signed in' }),
        ).toBeNull();
        await fireEvent.click(
            screen.getAllByRole('button', { name: 'Close' })[0],
        );

        // Closed; jsdom cannot tell when the dialog's exit has finished, so the
        // end-to-end suite checks that it leaves the page and returns focus.
        await waitFor(() =>
            expect(
                screen.queryByRole('dialog')?.getAttribute('data-state') ??
                    'closed',
            ).toBe('closed'),
        );
        expect(reload).not.toHaveBeenCalled();
    });

    it('reloads once the session has ended, so that the server asks for a sign-in', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        props.session = {
            now,
            idleEndsAt: now + 2,
            lifetimeEndsAt: now + 9_999,
        };
        render(SessionWarning);

        await act(() => vi.advanceTimersByTime(3_000));
        await act(() => vi.advanceTimersByTime(3_000));

        expect(reload).toHaveBeenCalledTimes(1);
        expect(reload).toHaveBeenCalledWith();
    });

    it('measures against the server clock, not the browser clock', () => {
        props.session = {
            now: now - 3_600,
            idleEndsAt: now - 3_600 + 100,
            lifetimeEndsAt: now + 9_999,
        };
        render(SessionWarning);

        expect(screen.getByRole('dialog').textContent).toContain('1:40');
    });
});

function cleanupSession(): void {
    document.body.innerHTML = '';
}
