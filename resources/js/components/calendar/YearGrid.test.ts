import { page } from '@inertiajs/svelte';
import { render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { tallyYear, yearMonths } from '@/lib/calendar';
import type { CalendarBooking } from '@/lib/calendar';
import { expectNoAxeViolations } from '@/test/axe';
import YearGrid from './YearGrid.svelte';

const props = page.props as Record<string, unknown>;
const days = yearMonths(2026).flatMap((month) =>
    month.positions.filter((day): day is string => day !== null),
);

function booking(
    id: number,
    title: string,
    first: string,
    last: string,
): CalendarBooking {
    return {
        id,
        title,
        kind: 'event',
        status: 'confirmed',
        cancelled: false,
        start: { day: first, minute: 600, at: id, offset: null },
        end: { day: last, minute: 660, at: id + 1, offset: null },
        rooms: [],
        equipment: false,
        resources: [],
        colour: null,
        mine: false,
        roomApproval: null,
        equipmentApproval: null,
    };
}

const tally = tallyYear(
    [
        booking(1, 'Rorate', '2026-12-08', '2026-12-08'),
        booking(2, 'Konzert', '2026-12-08', '2026-12-08'),
        booking(3, 'Lager', '2026-12-07', '2026-12-09'),
        booking(4, 'Probe', '2026-12-08', '2026-12-08'),
    ],
    days,
);

function grid(more: Record<string, unknown> = {}) {
    return render(YearGrid, {
        props: {
            year: 2026,
            today: '2026-12-10',
            selected: '2026-12-08',
            tally,
            heat: false,
            threshold: 3,
            labels: false,
            complete: null,
            entries: {
                '2026-12-08': [
                    {
                        kind: 'public_holiday',
                        label: 'Mariä Empfängnis',
                        token: 4,
                    },
                ],
            },
            absences: { '2026-12-09': ['Leave'] },
            address: (day: string) => `/calendar/year?date=${day}`,
            ...more,
        },
    }).container;
}

function dayOf(container: HTMLElement, day: string): HTMLElement {
    return container.querySelector(`a[data-day="${day}"]`) as HTMLElement;
}

describe('YearGrid', () => {
    beforeEach(() => {
        props.formatting = {
            locale: 'en-GB',
            timeZone: 'Europe/Zurich',
            dateOrder: 'dmy',
            weekStart: 1,
        };
    });

    afterEach(() => {
        delete props.formatting;
    });

    it('@FR-CAL-012 @FR-CAL-015 @FR-CAL-017 @FR-CAL-018 @NFR-A11Y-008 shows twelve labelled months whose dates count their bookings and name their marks', () => {
        const container = grid();
        const months = [
            ...container.querySelectorAll('section[data-test="year-month"]'),
        ];
        expect(months).toHaveLength(12);
        expect(months[1].querySelector('h3')?.textContent).toBe('February');
        // Every date once; the positions that are no date offer nothing.
        expect(
            container.querySelectorAll('a[data-test="year-day"]'),
        ).toHaveLength(365);
        expect(
            container.querySelectorAll('[data-test="year-none"]'),
        ).toHaveLength(12 * 31 - 365);
        expect(months[1].querySelectorAll('a')).toHaveLength(28);
        const eighth = dayOf(container, '2026-12-08');
        expect(eighth.getAttribute('href')).toBe(
            '/calendar/year?date=2026-12-08',
        );
        expect(eighth.getAttribute('aria-current')).toBe('date');
        expect(eighth.textContent).toContain('Tuesday, 8 December');
        expect(
            eighth.querySelector('[data-test="year-count"]')?.textContent,
        ).toContain('4 bookings');
        expect(eighth.textContent).toContain(
            'Public holidays: Mariä Empfängnis',
        );
        expect(
            eighth
                .querySelector(
                    '[data-test="year-entry"] [data-slot="value-marker"]',
                )
                ?.getAttribute('data-token'),
        ).toBe('4');
        // A booking over several days counts on each; a day without bookings shows no count.
        expect(
            dayOf(container, '2026-12-09').querySelector(
                '[data-test="year-count"]',
            )?.textContent,
        ).toContain('1 booking');
        expect(dayOf(container, '2026-12-09').textContent).toContain(
            'Absent: Leave',
        );
        expect(
            dayOf(container, '2026-12-10').querySelector(
                '[data-test="year-count"]',
            ),
        ).toBeNull();
        expect(dayOf(container, '2026-12-10').textContent).toContain('Today');
        // Weekends differ by more than colour: their weekday is named and their border is dashed.
        expect(dayOf(container, '2026-12-12').dataset.weekend).toBe('true');
        expect(dayOf(container, '2026-12-12').className).toContain(
            'border-dashed',
        );
        expect(
            container.querySelectorAll('[data-test="year-label"]'),
        ).toHaveLength(0);
    });

    // Its own test: axe over 365 dates takes most of the time a test may take.
    it('@FR-CAL-012 @NFR-A11Y-008 has no accessibility violations', async () => {
        await expectNoAxeViolations(grid());
    });

    it('@FR-CAL-013 @FR-CAL-014 shades the heat map by the bookings that start on a day against the threshold', () => {
        const container = grid({ heat: true });
        // Three bookings start on the 8th; the camp started on the 7th and only occupies the 9th.
        expect(dayOf(container, '2026-12-08').dataset.heat).toBe('high');
        expect(
            dayOf(container, '2026-12-08').querySelector(
                '[data-test="year-count"]',
            )?.className,
        ).toContain('font-bold');
        expect(dayOf(container, '2026-12-08').textContent).toContain(
            '3 or more bookings start',
        );
        expect(dayOf(container, '2026-12-09').dataset.heat).toBe('normal');
        expect(dayOf(container, '2026-12-10').dataset.heat).toBe('empty');
        expect(
            grid({ heat: true, threshold: 4 })
                .querySelector('a[data-day="2026-12-08"]')
                ?.getAttribute('data-heat'),
        ).toBe('normal');
    });

    it('@FR-CAL-016 names the first two bookings of a day when labels are on', () => {
        const labels = [
            ...dayOf(grid({ labels: true }), '2026-12-08').querySelectorAll(
                '[data-test="year-label"]',
            ),
        ];
        expect(labels.map((label) => label.textContent)).toEqual([
            'Rorate',
            'Konzert',
        ]);
    });

    it('@FR-CAL-015 says a day after the last one counted completely is not counted', () => {
        const container = grid({ complete: '2026-12-08' });
        expect(
            dayOf(container, '2026-12-08').querySelector(
                '[data-test="year-count"]',
            ),
        ).not.toBeNull();
        expect(
            dayOf(container, '2026-12-09').querySelector(
                '[data-test="year-uncounted"]',
            )?.textContent,
        ).toBe('not counted');
    });
});
