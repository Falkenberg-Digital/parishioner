import { page } from '@inertiajs/svelte';
import { render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { CalendarBooking } from '@/lib/calendar';
import { expectNoAxeViolations } from '@/test/axe';
import DayGrid from './DayGrid.svelte';

const props = page.props as Record<string, unknown>;
const day = '2026-12-10';

function booking(
    id: number,
    title: string,
    start: number,
    end: number,
    more: Partial<CalendarBooking> = {},
): CalendarBooking {
    const at = (minute: number) =>
        Date.parse(`${day}T00:00:00Z`) / 1000 + minute * 60 - 3600;

    return {
        id,
        title,
        kind: 'event',
        status: 'confirmed',
        cancelled: false,
        start: { day, minute: start, at: at(start), offset: null },
        end: { day, minute: end, at: at(end), offset: null },
        rooms: [],
        equipment: false,
        resources: ['room:1'],
        colour: null,
        mine: false,
        roomApproval: null,
        equipmentApproval: null,
        reason: null,
        ...more,
    };
}

const columns = [
    { key: 'room:1', kind: 'room', id: 1, name: 'Saal', active: true },
    { key: 'room:2', kind: 'room', id: 2, name: 'Foyer', active: true },
];
const bookings = [
    booking(1, 'Konzert', 18 * 60, 20 * 60),
    booking(2, 'Probe', 19 * 60, 21 * 60, { status: 'planned' }),
    booking(3, 'Umbau', 0, 6 * 60, {
        kind: 'blocked_period',
        status: null,
        reason: 'Renovation',
        resources: ['room:2'],
    }),
];

function grid(more: Record<string, unknown> = {}) {
    return render(DayGrid, {
        props: {
            day,
            columns,
            bookings,
            conflicts: { 1: ['soft'], 2: ['soft'] },
            unavailable: {
                'room:1': [{ booking: 1, type: 'taken', from: 1080, to: 1200 }],
                'room:2': [
                    { booking: 1, type: 'coupled', from: 1080, to: 1200 },
                    { booking: 9, type: 'tight', from: 0, to: 1440 },
                ],
            },
            mayCreate: true,
            clock: {},
            ...more,
        },
    }).container;
}

describe('DayGrid', () => {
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

    it('@FR-CAL-049 @FR-CAL-053 @FR-CAL-055 @NFR-A11Y-008 makes each resource a labelled region with its bookings, conflicts and blocks', async () => {
        const container = grid();
        const regions = [
            ...container.querySelectorAll('section[data-test="column"]'),
        ];
        expect(regions).toHaveLength(2);
        expect(regions[0].querySelector('h3')?.textContent).toBe('Saal');
        const hall = [
            ...regions[0].querySelectorAll('a[data-test="booking-block"]'),
        ];
        expect(hall.map((link) => link.getAttribute('href'))).toEqual([
            '/bookings/1',
            '/bookings/2',
        ]);
        // The overlapping bookings stand side by side and name their conflict.
        expect((hall[0].parentElement as HTMLElement).style.width).toBe('50%');
        expect(hall[0].textContent).toContain('Soft conflict');
        expect(hall[1].textContent).toContain('Planned');
        // A blocked period names its reason; the foyer names the time the hall takes from it.
        const foyer = regions[1];
        expect(
            foyer.querySelector('a[data-booking="3"]')?.textContent,
        ).toContain('Blocked: Renovation');
        expect(
            foyer.querySelector('[data-test="unavailable"]')?.textContent,
        ).toContain('Not available 18:00 – 20:00: a coupled room is booked');
        // The hall's own booking is shown as itself, not again as unavailable time.
        expect(
            regions[0].querySelector('[data-test="unavailable"]'),
        ).toBeNull();
        await expectNoAxeViolations(container);
    });

    it('@FR-CAL-052 @FR-CAL-010 says as text that a booking is cancelled', () => {
        const container = grid({
            bookings: [
                ...bookings,
                booking(4, 'Abgesagt', 14 * 60, 15 * 60, {
                    status: 'cancelled',
                    cancelled: true,
                    resources: ['room:2'],
                }),
            ],
        });
        expect(
            container.querySelector('a[data-booking="4"]')?.textContent,
        ).toContain('Cancelled');
    });

    it('@FR-CAL-054 offers the free time as links that start a booking, and only to a reader who may create one', () => {
        const container = grid();
        const hall = container.querySelector(
            '[data-test="free-time"][data-column="room:1"]',
        )!;
        const runs = [...hall.querySelectorAll('a[data-test="free-run"]')];
        expect(runs.map((run) => run.textContent)).toEqual([
            'Book 00:00 – 18:00',
            'Book 21:00 – 24:00',
        ]);
        expect(runs[1].getAttribute('href')).toBe(
            '/bookings/create?start=2026-12-10T21%3A00&end=2026-12-11T00%3A00&room=1',
        );
        const foyer = container.querySelector(
            '[data-test="free-time"][data-column="room:2"]',
        )!;
        expect(foyer.textContent).toContain('tight turnaround');
        expect(foyer.querySelectorAll('a')[0]?.getAttribute('href')).toBe(
            '/bookings/create?start=2026-12-10T06%3A00&end=2026-12-10T18%3A00&room=2',
        );
        // Each free half hour starts a booking for the pointer.
        const cells = container.querySelectorAll(
            '[data-column="room:1"] [data-test="free-cell"]',
        );
        expect(cells).toHaveLength(42);
        expect(cells[0].getAttribute('tabindex')).toBe('-1');

        const reader = grid({ mayCreate: false });
        expect(reader.querySelectorAll('[data-test="free-run"]')).toHaveLength(
            0,
        );
        expect(reader.querySelectorAll('[data-test="free-cell"]')).toHaveLength(
            0,
        );
        expect(
            reader.querySelector('[data-test="free-time"]')?.textContent,
        ).toContain('00:00 – 18:00');
    });

    it('@FR-CAL-064 keeps the hour the clocks skip out of the free time', () => {
        const container = grid({
            clock: { [day]: { skipped: [120, 180] } },
            bookings: [],
            unavailable: {},
        });
        const runs = [
            ...container.querySelectorAll(
                '[data-column="room:1"] a[data-test="free-run"]',
            ),
        ];
        expect(runs.map((run) => run.textContent)).toEqual([
            'Book 00:00 – 02:00',
            'Book 03:00 – 24:00',
        ]);
        expect(container.textContent).toContain('This hour does not exist');
    });
});
