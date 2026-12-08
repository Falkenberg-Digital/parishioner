import { page } from '@inertiajs/svelte';
import { render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { CalendarBooking } from '@/lib/calendar';
import { expectNoAxeViolations } from '@/test/axe';
import WeekGrid from './WeekGrid.svelte';

const props = page.props as Record<string, unknown>;
const days = [
    '2026-12-07',
    '2026-12-08',
    '2026-12-09',
    '2026-12-10',
    '2026-12-11',
    '2026-12-12',
    '2026-12-13',
];

function booking(
    id: number,
    title: string,
    start: [string, number],
    end: [string, number],
    more: Partial<CalendarBooking> = {},
): CalendarBooking {
    const at = (day: string, minute: number) =>
        Date.parse(`${day}T00:00:00Z`) / 1000 + minute * 60 - 3600;

    return {
        id,
        title,
        kind: 'event',
        status: 'planned',
        cancelled: false,
        start: {
            day: start[0],
            minute: start[1],
            at: at(...start),
            offset: null,
        },
        end: { day: end[0], minute: end[1], at: at(...end), offset: null },
        rooms: ['Saal'],
        equipment: false,
        resources: [],
        colour: null,
        mine: false,
        roomApproval: null,
        equipmentApproval: null,
        ...more,
    };
}

const bookings = [
    booking(2, 'Vesper', ['2026-12-08', 17 * 60], ['2026-12-08', 18 * 60]),
    booking(
        1,
        'Rorate',
        ['2026-12-08', 6 * 60 + 30],
        ['2026-12-08', 7 * 60 + 30],
        {
            mine: true,
            roomApproval: 'approved',
            equipment: true,
            equipmentApproval: 'not_approved',
            colour: { token: 3, label: 'Gottesdienst' },
        },
    ),
    booking(3, 'Lager', ['2026-12-05', 15 * 60], ['2026-12-08', 11 * 60], {
        status: 'cancelled',
        cancelled: true,
    }),
];

function grid(more: Record<string, unknown> = {}) {
    return render(WeekGrid, {
        props: {
            days,
            today: '2026-12-10',
            bookings,
            split: true,
            own: false,
            approvals: false,
            entries: {
                '2026-12-08': [
                    {
                        kind: 'public_holiday',
                        label: 'Mariä Empfängnis',
                        token: 4,
                    },
                ],
            },
            clock: {},
            ...more,
        },
    }).container;
}

describe('WeekGrid', () => {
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

    it('@FR-CAL-036 @FR-CAL-010 @FR-CAL-040 @FR-CAL-048 @NFR-A11Y-008 makes each day a labelled region with its bookings as links in order of start', async () => {
        const container = grid();
        const regions = [
            ...container.querySelectorAll('section[data-test="day"]'),
        ];
        expect(regions).toHaveLength(7);
        const tuesday = regions[1];
        const heading = tuesday.querySelector('h3')!;
        expect(tuesday.getAttribute('aria-labelledby')).toBe(heading.id);
        expect(heading.textContent).toContain('Tuesday');
        expect(heading.textContent).toContain('08/12/2026');
        expect(tuesday.textContent).toContain(
            'Public holidays: Mariä Empfängnis',
        );
        // A day entry shows the colour of its kind beside its name (FR-CAL-009).
        expect(
            container
                .querySelectorAll('[data-test="day-head"]')[1]
                .querySelector('[data-slot="value-marker"]')
                ?.getAttribute('data-token'),
        ).toBe('4');
        const links = [...tuesday.querySelectorAll('a')];
        expect(links.map((link) => link.getAttribute('href'))).toEqual([
            '/bookings/3',
            '/bookings/1',
            '/bookings/2',
        ]);
        expect(links[1].textContent).toContain('Rorate');
        expect(links[1].textContent).toContain('06:30 – 07:30');
        expect(links[1].textContent).toContain('Saal');
        expect(links[1].textContent).toContain('Event');
        expect(links[1].textContent).toContain('Planned');
        expect(
            links[1].querySelector('[data-slot="value-marker"]')?.textContent,
        ).toContain('Gottesdienst');
        // A booking that began on an earlier day says so, and a cancelled one says it is cancelled.
        expect(links[0].textContent).toContain('from before – 11:00');
        expect(links[0].textContent).toContain('Cancelled');
        expect(regions[3].querySelector('h3')?.textContent).toContain('Today');
        await expectNoAxeViolations(container);
        // A week without today marks no day as today.
        expect(grid({ today: '2026-12-20' }).textContent).not.toContain(
            'Today',
        );
    });

    it('@FR-CAL-036 @FR-CAL-042 @FR-CAL-043 marks mine and adds the approvals only when asked', () => {
        const plain = grid();
        expect(plain.textContent).not.toContain('Mine');
        expect(plain.textContent).not.toContain('Room approval');
        expect(plain.textContent).not.toContain('Equipment approval');
        const marked = grid({ own: true, approvals: true });
        const rorate = marked.querySelector('a[data-booking="1"]')!;
        expect(rorate.textContent).toContain('Mine');
        expect(rorate.textContent).toContain('Room approval: Approved');
        expect(rorate.textContent).toContain(
            'Equipment approval: Not approved',
        );
        // Neither the marker nor the approvals hide a booking.
        expect(marked.querySelectorAll('a[data-booking]')).toHaveLength(
            plain.querySelectorAll('a[data-booking]').length,
        );
        expect(
            marked.querySelector('a[data-booking="2"]')?.textContent,
        ).not.toContain('Mine');
    });

    it('@FR-CAL-041 draws a booking over several days as one bar when not split', async () => {
        const container = grid({ split: false });
        const bars = [
            ...container.querySelectorAll('[data-test="booking-bar"]'),
        ];
        expect(bars).toHaveLength(1);
        expect(bars[0].textContent).toContain('Lager');
        expect(
            container.querySelectorAll('[data-test="booking-block"]'),
        ).toHaveLength(2);
        expect(
            grid().querySelectorAll('[data-test="booking-bar"]'),
        ).toHaveLength(0);
        await expectNoAxeViolations(container);
    });

    it('@NFR-A11Y-008 lets the keyboard alone scroll the hours', () => {
        const scroller = grid().querySelector('[data-test="week-scroller"]')!;
        expect(scroller.getAttribute('tabindex')).toBe('0');
        expect(scroller.getAttribute('role')).toBe('region');
        expect(scroller.getAttribute('aria-label')).toBe('Hours of the week');
    });

    it('@FR-CAL-064 marks the hour the clocks skip as not existing', () => {
        const container = grid({
            clock: { '2026-12-09': { skipped: [120, 180] } },
            bookings: [],
        });
        const skipped = container.querySelector(
            '[data-day="2026-12-09"] [data-test="skipped-hour"]',
        ) as HTMLElement;
        expect(skipped.textContent).toContain('This hour does not exist');
        expect(skipped.style.top).toBe('6rem');
        expect(skipped.style.height).toBe('3rem');
        expect(container.textContent).toContain('Clocks go forward');
    });
});
