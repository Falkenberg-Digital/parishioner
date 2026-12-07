import { page } from '@inertiajs/svelte';
import { render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { CalendarBooking } from '@/lib/calendar';
import { expectNoAxeViolations } from '@/test/axe';
import MonthGrid from './MonthGrid.svelte';

const props = page.props as Record<string, unknown>;
const days = Array.from(
    { length: 31 },
    (_, day) => `2026-12-${String(day + 1).padStart(2, '0')}`,
);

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
        rooms: [],
        equipment: false,
        resources: [],
        colour: null,
        mine: false,
        roomApproval: null,
        equipmentApproval: null,
        ...more,
    };
}

const rorate = booking(
    1,
    'Rorate',
    ['2026-12-08', 6 * 60 + 30],
    ['2026-12-08', 7 * 60 + 30],
    { colour: { token: 3, label: 'Gottesdienst' } },
);
const lager = booking(
    2,
    'Lager',
    ['2026-11-28', 15 * 60],
    ['2026-12-02', 11 * 60],
    {
        status: 'cancelled',
        cancelled: true,
    },
);
const silvester = booking(
    3,
    'Silvester',
    ['2026-12-31', 20 * 60],
    ['2027-01-01', 2 * 60],
);

function grid(more: Record<string, unknown> = {}) {
    return render(MonthGrid, {
        props: {
            days,
            today: '2026-12-10',
            titles: true,
            entries: {
                '2026-12-08': [
                    {
                        kind: 'public_holiday',
                        label: 'Mariä Empfängnis',
                        token: 4,
                    },
                ],
            },
            rows: [
                {
                    key: '1',
                    heading: 'Row 1',
                    bookings: [silvester, rorate, lager],
                },
                { key: '2', heading: 'Row 2', detail: 'Zentrum', bookings: [] },
            ],
            ...more,
        },
    }).container;
}

describe('MonthGrid', () => {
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

    it('@FR-CAL-024 @FR-CAL-032 @FR-CAL-033 heads one column per day with its number and weekday, today and the weekends', async () => {
        const container = grid();
        const heads = [
            ...container.querySelectorAll('[data-test="month-day"]'),
        ];
        expect(heads).toHaveLength(31);
        expect(heads[0].textContent).toContain('1');
        expect(heads[0].textContent).toContain('Tue');
        expect(heads[7].textContent).toContain(
            'Public holidays: Mariä Empfängnis',
        );
        expect(
            heads[7]
                .querySelector('[data-slot="value-marker"]')
                ?.getAttribute('data-token'),
        ).toBe('4');
        // Today is named as text, in the list of days that assistive technology reads.
        expect(heads[9].textContent).toContain('Today');
        expect(
            container.querySelectorAll('[data-test="month-today"]'),
        ).toHaveLength(1);
        expect(
            grid({ today: '2027-01-10' }).querySelectorAll(
                '[data-test="month-today"]',
            ),
        ).toHaveLength(0);
        // Weekends differ by their border style as well as their shade.
        const weekends = heads.filter(
            (head) => head.getAttribute('data-weekend') === 'true',
        );
        expect(weekends.map((head) => head.getAttribute('data-day'))).toContain(
            '2026-12-05',
        );
        expect(weekends).toHaveLength(8);
        expect(weekends[0].className).toContain('border-dashed');
        await expectNoAxeViolations(container);
    });

    it('@FR-CAL-025 @FR-CAL-026 @NFR-A11Y-008 makes each row a labelled region whose bars are links in order of start', async () => {
        const container = grid();
        const rows = [
            ...container.querySelectorAll('section[data-test="month-row"]'),
        ];
        expect(rows).toHaveLength(2);
        const heading = rows[0].querySelector('h3')!;
        expect(rows[0].getAttribute('aria-labelledby')).toBe(heading.id);
        expect(heading.textContent).toBe('Row 1');
        expect(
            rows[0].querySelector('[data-test="month-row-count"]')?.textContent,
        ).toBe('3 bookings');
        const links = [...rows[0].querySelectorAll('a')];
        expect(links.map((link) => link.getAttribute('href'))).toEqual([
            '/bookings/2',
            '/bookings/1',
            '/bookings/3',
        ]);
        // Clipped at the month: the camp begins in the first column and says it began earlier.
        const camp = links[0].parentElement as HTMLElement;
        expect(camp.style.gridColumn).toBe('1 / 3');
        expect(links[0].textContent).toContain(
            'from before – 02/12/2026 11:00, Cancelled',
        );
        expect(links[0].getAttribute('title')).toBe(
            'Lager: from before – 02/12/2026 11:00, Cancelled',
        );
        expect(
            links[0].querySelector('[data-test="month-bar-title"]')?.className,
        ).toContain('line-through');
        expect((links[2].parentElement as HTMLElement).style.gridColumn).toBe(
            '31 / 32',
        );
        expect(links[2].textContent).toContain('goes on');
        expect(links[1].textContent).toContain('Rorate');
        expect(
            links[1].querySelector('[data-slot="value-marker"]')?.textContent,
        ).toContain('Gottesdienst');
        expect(rows[1].textContent).toContain('Zentrum');
        expect(rows[1].textContent).toContain('No bookings in this month.');
        await expectNoAxeViolations(container);
    });

    it('@FR-CAL-030 leaves the titles off the bars and keeps them as their name and summary', () => {
        const links = [
            ...grid({ titles: false }).querySelectorAll(
                'a[data-test="month-bar"]',
            ),
        ];
        expect(links).toHaveLength(3);
        expect(
            links[1].querySelector('[data-test="month-bar-title"]'),
        ).toBeNull();
        expect(links[1].querySelector('.sr-only')?.textContent).toBe('Rorate');
        expect(links[1].getAttribute('title')).toContain('Rorate');
    });

    it('@FR-CAL-034 gives every one of 200 bookings its own bar', () => {
        const many = Array.from({ length: 200 }, (_, index) =>
            booking(
                index + 1,
                `B${index + 1}`,
                [days[index % 31], 600],
                [days[index % 31], 660],
            ),
        );
        const container = grid({
            rows: [{ key: '1', heading: 'Row 1', bookings: many }],
        });
        const bars = [...container.querySelectorAll('[data-test="month-bar"]')];
        expect(bars).toHaveLength(200);
        // No two bars share a day and a lane.
        const places = bars.map((bar) => {
            const item = bar.parentElement as HTMLElement;

            return `${item.style.gridColumn}|${item.style.gridRow}`;
        });
        expect(new Set(places).size).toBe(200);
    });

    it('@NFR-A11Y-008 lets the keyboard alone scroll the month sideways', () => {
        const region = grid().querySelector('[data-test="month-grid"]')!;
        expect(region.getAttribute('tabindex')).toBe('0');
        expect(region.getAttribute('aria-label')).toBe(
            'Days and rows of the month',
        );
    });
});
