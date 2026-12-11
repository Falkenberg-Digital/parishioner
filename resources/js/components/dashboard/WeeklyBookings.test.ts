import { page } from '@inertiajs/svelte';
import { fireEvent, render } from '@testing-library/svelte';
import { beforeEach, describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import WeeklyBookings, { type Week } from './WeeklyBookings.svelte';

const week = (number: number, values: Partial<Week> = {}): Week => ({
    first: new Date(Date.UTC(2026, 8, 14 + number * 7))
        .toISOString()
        .slice(0, 10),
    events: 0,
    rentals: 0,
    blocked_periods: 0,
    last_year: null,
    ...values,
});

const weeks = (values: Record<number, Partial<Week>> = {}): Week[] =>
    Array.from({ length: 25 }, (_, number) => week(number, values[number]));

const all = (container: Element, test: string) =>
    Array.from(container.querySelectorAll(`[data-test="${test}"]`));

/** Points at a week of the chart, which is 800 wide with 36 for the scale. */
function pointAt(container: Element, number: number) {
    const chart = all(container, 'weekly-bookings')[0];
    const event = new MouseEvent('pointermove', {
        bubbles: true,
        clientX: 36 + ((800 - 36) / 25) * (number + 0.5),
    });

    return fireEvent(chart, event);
}

describe('WeeklyBookings', () => {
    beforeEach(() => {
        (page.props as Record<string, unknown>).formatting = {
            locale: 'de-CH',
            timeZone: 'Europe/Zurich',
            dateOrder: 'dmy',
            weekStart: 1,
        };
    });

    it('says so when there is nothing to show', () => {
        const { container } = render(WeeklyBookings, { weeks: weeks() });

        expect(all(container, 'no-bookings')).toHaveLength(1);
        expect(container.querySelector('svg')).toBeNull();
    });

    it('stacks the kinds of a week that has some', async () => {
        const { container } = render(WeeklyBookings, {
            weeks: weeks({
                3: { events: 4, rentals: 2, blocked_periods: 1 },
                5: { rentals: 3 },
            }),
        });

        const columns = all(container, 'week');
        expect(columns).toHaveLength(25);
        expect(columns[3].querySelectorAll('path')).toHaveLength(3);
        expect(columns[5].querySelectorAll('path')).toHaveLength(1);
        expect(columns[0].querySelectorAll('path')).toHaveLength(0);
        await expectNoAxeViolations(container);
    });

    it('draws last year only when there is one', () => {
        const without = render(WeeklyBookings, {
            weeks: weeks({ 3: { events: 4 } }),
        });
        expect(all(without.container, 'last-year')).toHaveLength(0);

        const last = Object.fromEntries(
            Array.from({ length: 25 }, (_, number) => [
                number,
                { last_year: number },
            ]),
        );
        const { container } = render(WeeklyBookings, { weeks: weeks(last) });
        expect(
            all(container, 'last-year')[0].getAttribute('points')?.split(' '),
        ).toHaveLength(25);
    });

    it('shows the numbers of the week pointed at', async () => {
        const { container } = render(WeeklyBookings, {
            weeks: weeks({ 3: { events: 41, rentals: 2, last_year: 37 } }),
        });

        await pointAt(container, 3);
        const details = all(container, 'week-details')[0].textContent;
        expect(details).toContain('41');
        expect(details).toContain('37');

        await fireEvent.pointerLeave(all(container, 'weekly-bookings')[0]);
        expect(all(container, 'week-details')).toHaveLength(0);
    });

    it('holds every number in a table too', () => {
        const { container } = render(WeeklyBookings, {
            weeks: weeks({
                24: {
                    events: 1234,
                    rentals: 5,
                    blocked_periods: 6,
                    last_year: 7,
                },
            }),
        });

        const rows = container.querySelectorAll(
            '[data-test="weeks-table"] tbody tr',
        );
        expect(rows).toHaveLength(25);
        expect(
            Array.from(rows[24].querySelectorAll('td'), (cell) =>
                cell.textContent?.trim(),
            ),
        ).toEqual(['1234', '5', '6', '7']);
    });
});
