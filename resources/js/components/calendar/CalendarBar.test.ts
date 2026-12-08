import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import CalendarBar from './CalendarBar.svelte';

function bar(more: Record<string, unknown> = {}) {
    return render(CalendarBar, {
        props: {
            title: 'Week 50',
            navigation: 'Move the week',
            period: '07.–13.12.2026',
            previous: {
                href: '/calendar/week?date=2026-11-30',
                label: 'Previous week',
            },
            present: { href: '/calendar/week', label: 'Today' },
            next: {
                href: '/calendar/week?date=2026-12-14',
                label: 'Next week',
            },
            jumps: [
                {
                    key: 'nextYear',
                    href: '/calendar/week?date=2027-12-07',
                    label: 'One year ahead',
                },
            ],
            date: '2026-12-07',
            address: (day: string) => `/calendar/week?date=${day}`,
            ...more,
        },
    }).container;
}

describe('CalendarBar', () => {
    it('@FR-CAL-047 @NFR-A11Y-008 sets the title and its period on one line, with named steps and the jumps in a menu', async () => {
        const container = bar();
        expect(container.querySelector('h1')?.textContent).toBe('Week 50');
        expect(
            container.querySelector('[data-test="calendar-period"]')
                ?.textContent,
        ).toBe('07.–13.12.2026');
        const previous = container.querySelector(
            '[data-test="step-previous"]',
        )!;
        expect(previous.getAttribute('aria-label')).toBe('Previous week');
        expect(previous.getAttribute('href')).toBe(
            '/calendar/week?date=2026-11-30',
        );
        expect(
            container.querySelector('[data-test="step-today"]')?.textContent,
        ).toBe('Today');
        const menu = container.querySelector(
            'details[data-test="calendar-jump"]',
        ) as HTMLDetailsElement;
        expect(menu.open).toBe(false);
        expect(
            menu
                .querySelector('[data-test="step-nextYear"]')
                ?.getAttribute('href'),
        ).toBe('/calendar/week?date=2027-12-07');
        await expectNoAxeViolations(container);
    });

    it('closes the jumps on Escape and on a click outside them', () => {
        const container = bar();
        const menu = container.querySelector(
            'details[data-test="calendar-jump"]',
        ) as HTMLDetailsElement;
        menu.open = true;
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(menu.open).toBe(false);
        menu.open = true;
        document.body.dispatchEvent(
            new PointerEvent('pointerdown', { bubbles: true }),
        );
        expect(menu.open).toBe(false);
    });

    it('@FR-CAL-022 @NFR-A11Y-012 states the list and the parish on paper, and nothing of the controls', () => {
        const container = bar({ scope: 'List: All bookings · All parishes' });
        const scope = container.querySelector('[data-test="print-scope"]')!;
        expect(scope.textContent).toBe('List: All bookings · All parishes');
        expect(scope.classList).toContain('print:block');
        for (const control of ['calendar-steps', 'calendar-go']) {
            expect(
                container.querySelector(`[data-test="${control}"]`)?.classList,
            ).toContain('print:hidden');
        }
        expect(bar().querySelector('[data-test="print-scope"]')).toBeNull();
    });
});
