import { page as inertia, router } from '@inertiajs/svelte';
import { fireEvent, render, waitFor } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { joined, viewQuery } from '@/lib/results';
import type { Cell, ViewState } from '@/lib/results';
import { expectNoAxeViolations } from '@/test/axe';
import ResultTable from './ResultTable.svelte';

const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);

const props = inertia.props as Record<string, unknown>;

const view: ViewState = {
    sort: '',
    page: 2,
    size: 50,
    past: false,
    pastDefault: false,
    q: '',
    parish: null,
    from: null,
    until: null,
    sep: '',
    stat: '',
    colour: '',
    cols: '',
    sizes: [25, 50],
};

const column = (
    attribute: string,
    label: string,
    sortable = true,
    counted = false,
) => ({
    attribute,
    label,
    width: 'medium',
    sortable,
    counted,
});

const booking = (
    id: number,
    cells: Cell[],
    more: Record<string, unknown> = {},
) => ({
    id,
    title: `Booking ${id}`,
    resources: false,
    series: null,
    duplicable: false,
    kind: 'event',
    status: 'planned',
    rentalStatus: null,
    past: false,
    cancelled: false,
    cells,
    colour: null,
    before: [],
    ...more,
});

const result = (more: Record<string, unknown> = {}) => ({
    total: 120,
    pages: 3,
    page: 2,
    first: 51,
    last: 100,
    columns: [
        column('start', 'Start'),
        column('title', 'Title'),
        column('status', 'Status'),
        column('room_approval_state', 'Room approval'),
        column('involved_persons', 'Persons involved', false),
    ],
    omitted: [],
    choosable: [
        { name: 'start', label: 'Start' },
        { name: 'title', label: 'Title' },
        { name: 'rooms', label: 'Rooms' },
    ],
    personal: false,
    columnLimit: 20,
    sort: [{ attribute: 'start', descending: false }],
    stored: [{ attribute: 'start', descending: false }],
    fallback: false,
    separable: true,
    colour: null,
    uncoloured: false,
    colours: [
        { name: 'default', label: 'List default (booking kind)' },
        { name: 'status', label: 'Status' },
        { name: 'series_member', label: 'Series, each in its own colour' },
    ],
    storedColour: 'default',
    statistic: null,
    parishes: [
        { value: 1, label: 'St. Martin' },
        { value: 2, label: 'St. Josef' },
    ],
    bookings: [
        booking(1, [
            { t: 'instant', v: 1_797_786_000 },
            { t: 'title', v: 'Adventskonzert' },
            { t: 'state', v: '' },
            { t: 'approval', v: 'approved' },
            { t: 'text', v: 'Anna Muster, Beat Beispiel' },
        ]),
        booking(
            2,
            [
                { t: 'instant', v: 1_797_793_200 },
                { t: 'title', v: 'Sperrung' },
                { t: 'text', v: '' },
                { t: 'text', v: '' },
                { t: 'text', v: '' },
            ],
            {
                kind: 'blocked_period',
                status: null,
                past: true,
                cancelled: true,
            },
        ),
    ],
    ...more,
});

const address = (next: ViewState) => joined('/lists/3', viewQuery(next));
const columns = vi.fn();

// A link is written in full; the test reads what follows the origin.
const href = (container: HTMLElement, test: string, position = 0) =>
    (
        container
            .querySelectorAll(`[data-test="${test}"]`)
            [position]?.getAttribute('href') ?? ''
    ).replace(/^https?:\/\/[^/]+/, '');

// The settings of the view open in a panel beside the table.
const openView = async (container: HTMLElement): Promise<void> => {
    const trigger = container.querySelector(
        '[data-test="view-options"]',
    ) as HTMLElement;
    const panel = () =>
        document.body.querySelector('[data-test="filter-past"]');

    if (panel() === null) {
        trigger.focus();
        await fireEvent.keyDown(trigger, { key: 'Enter' });

        if (panel() === null) {
            await fireEvent.click(trigger);
        }
    }

    await waitFor(() => expect(panel()).not.toBeNull());
};

// The panel of the view opens beside the table, not in it.
const inPanel = (test: string) =>
    document.body.querySelector(`[data-test="${test}"]`) as HTMLElement;

describe('ResultTable @FR-LST-042 @FR-LST-044 @FR-SRC-011', () => {
    beforeEach(() => {
        props.formatting = {
            locale: 'en-GB',
            timeZone: 'Europe/Zurich',
            dateOrder: 'dmy',
            weekStart: 1,
        };
        visit.mockClear();
    });

    afterEach(() => {
        delete props.formatting;
    });

    it('shows the count, the range, the columns and the cells of each booking @FR-LST-012 @FR-LST-045', async () => {
        const { container } = render(ResultTable, {
            props: { result: result(), view, address, columns },
        });
        const rows = container.querySelectorAll('[data-test="found-booking"]');
        const headings = [
            ...container.querySelectorAll('[data-test="result-column"]'),
        ].map((heading) => heading.textContent?.trim());

        expect(
            container.querySelector('[data-test="search-count"]')?.textContent,
        ).toContain('120');
        expect(
            container.querySelector('[data-test="result-range"]')?.textContent,
        ).toContain('51 to 100');
        expect(headings).toEqual([
            'Start',
            'Title',
            'Status',
            'Room approval',
            'Persons involved',
        ]);
        expect(rows).toHaveLength(2);
        expect(rows[0].textContent).toContain('Adventskonzert');
        expect(rows[0].textContent).toContain('Planned');
        expect(rows[0].textContent).toContain('Approved');
        expect(rows[0].textContent).toContain('Anna Muster, Beat Beispiel');
        // The booking is opened with the address of the result as the way back (FR-LST-057).
        expect(href(container, 'open-booking')).toBe(
            `/bookings/1?from=${encodeURIComponent('/lists/3?page=2')}`,
        );
        expect(
            container.querySelector('[data-test="actions-column"]'),
        ).toBeNull();
        expect(
            container.querySelector('[data-test="export-unavailable"]')
                ?.textContent,
        ).toContain('not yet available');
        expect(rows[0].querySelector('[data-test="label-past"]')).toBeNull();
        expect(rows[1].querySelector('[data-slot="status-badge"]')).toBeNull();
        // A booking that ended or was cancelled says so as text (FR-LST-057).
        expect(
            rows[1].querySelector('[data-test="label-past"]')?.textContent,
        ).toBe('past');
        expect(
            rows[1].querySelector('[data-test="label-cancelled"]')?.textContent,
        ).toBe('cancelled');
        expect(href(container, 'previous-page')).toBe('/lists/3');
        expect(href(container, 'next-page')).toBe('/lists/3?page=3');
        expect(
            container.querySelector('[data-test="page-of"]')?.textContent,
        ).toContain('2');
        expect(
            container.querySelector('[data-test="sort-fallback"]'),
        ).toBeNull();
        expect(
            container.querySelector('[data-test="omitted-columns"]'),
        ).toBeNull();
        await expectNoAxeViolations(container);
    });

    it('leads from a row to the availability of its resources and to its series, and shows states as labelled badges @FR-LST-056 @FR-LST-058 @FR-LST-059 @FR-LST-061 @FR-LST-064', async () => {
        const { container } = render(ResultTable, {
            props: {
                result: result({
                    columns: [
                        column('title', 'Title'),
                        column('room_conflict', 'Room conflicts', false),
                    ],
                    bookings: [
                        booking(
                            1,
                            [
                                { t: 'title', v: 'Adventskonzert' },
                                {
                                    t: 'badges',
                                    v: '',
                                    badges: [
                                        {
                                            label: 'Hard conflict',
                                            tone: 'danger',
                                        },
                                        {
                                            label: 'Soft conflict',
                                            tone: 'warning',
                                        },
                                    ],
                                },
                            ],
                            {
                                title: 'Adventskonzert',
                                resources: true,
                                series: 7,
                                duplicable: true,
                            },
                        ),
                        booking(
                            2,
                            [
                                { t: 'title', v: 'Sitzung' },
                                {
                                    t: 'badges',
                                    v: '',
                                    badges: [
                                        {
                                            label: 'No conflict',
                                            tone: 'neutral',
                                        },
                                    ],
                                },
                            ],
                            { before: ['December 2026'] },
                        ),
                    ],
                }),
                view,
                address,
                columns,
            },
        });
        const rows = container.querySelectorAll('[data-test="found-booking"]');
        const badges = (row: Element) =>
            [...row.querySelectorAll('[data-slot="status-badge"]')].map(
                (badge) => badge.textContent?.trim(),
            );

        expect(
            container.querySelector('[data-test="actions-column"]')
                ?.textContent,
        ).toBe('More');
        expect(badges(rows[0])).toEqual(['Hard conflict', 'Soft conflict']);
        expect(badges(rows[1])).toEqual(['No conflict']);
        expect(href(container, 'row-availability')).toBe(
            '/bookings/1/availability',
        );
        expect(
            container
                .querySelector('[data-test="row-availability"]')
                ?.getAttribute('aria-label'),
        ).toBe('Availability of the rooms and equipment of Adventskonzert');
        expect(href(container, 'row-series')).toBe('/series/7');
        expect(
            container
                .querySelector('[data-test="row-series"]')
                ?.getAttribute('aria-label'),
        ).toBe('Series of Adventskonzert');
        // Who may create a booking of the kind may duplicate this one (ADR-0081 item 2).
        expect(href(container, 'duplicate-row')).toBe('/bookings/1/duplicate');
        expect(
            container
                .querySelector('[data-test="duplicate-row"]')
                ?.getAttribute('aria-label'),
        ).toBe('Duplicate Adventskonzert');
        // A booking that offers none of them has an empty cell.
        expect(
            rows[1]
                .querySelector('[data-test="row-actions"]')
                ?.textContent?.trim(),
        ).toBe('');
        // A separator row spans the column of the actions as well.
        expect(
            container
                .querySelector('[data-test="separator"] td')
                ?.getAttribute('colspan'),
        ).toBe('3');
        await expectNoAxeViolations(container);
    });

    it('@NFR-A11Y-007 heads each column and names the booking of each row by its title', () => {
        const { container } = render(ResultTable, {
            props: { result: result(), view, address, columns },
        });
        const table = container.querySelector('table')!;
        const heads = [...table.querySelectorAll('thead th')];
        const row = table.querySelector('[data-test="found-booking"]')!;
        const cells = [...row.querySelectorAll('[data-test="result-cell"]')];

        expect(table.querySelector('caption')?.textContent).toBeTruthy();
        expect(
            heads.every((head) => head.getAttribute('scope') === 'col'),
        ).toBe(true);
        // Every cell sits under the heading of its column.
        expect(cells).toHaveLength(heads.length);
        // The title is the heading of its row, so a cell is announced with its booking.
        const header = row.querySelector('th[scope="row"]');
        expect(header?.textContent).toContain('Adventskonzert');
        expect(row.querySelectorAll('th')).toHaveLength(1);
    });

    it('sorts by a column heading and names the columns without sorting @FR-LST-043', () => {
        const { container } = render(ResultTable, {
            props: {
                result: result({
                    sort: [{ attribute: 'title', descending: false }],
                }),
                view: { ...view, sort: 'title' },
                address,
                columns,
            },
        });
        const headings = container.querySelectorAll(
            '[data-test="result-column"]',
        );

        expect(headings[0].getAttribute('aria-sort')).toBe('none');
        expect(headings[1].getAttribute('aria-sort')).toBe('ascending');
        expect(headings[4].hasAttribute('aria-sort')).toBe(false);
        expect(headings[4].querySelector('a')).toBeNull();
        // The stored order is not written; a new order starts on the first page.
        expect(href(container, 'sort-column', 0)).toBe('/lists/3');
        expect(href(container, 'sort-column', 1)).toBe('/lists/3?sort=-title');
        expect(href(container, 'sort-column', 2)).toBe('/lists/3?sort=status');
        expect(
            container
                .querySelectorAll('[data-test="sort-column"]')[1]
                .getAttribute('aria-label'),
        ).toBe('Sort by Title');
        // The stored order is one step away.
        expect(href(container, 'stored-order')).toBe('/lists/3');
        expect(
            container.querySelector('[data-test="unsortable-columns"]')
                ?.textContent,
        ).toContain('Persons involved');
    });

    it('says when the address asked for more rows than a page holds @NFR-PERF-012', () => {
        const plain = render(ResultTable, {
            props: { result: result(), view, address, columns },
        }).container;
        expect(plain.querySelector('[data-test="size-limited"]')).toBeNull();
        const limited = render(ResultTable, {
            props: {
                result: result(),
                view: { ...view, size: 200, limited: true },
                address,
                columns,
            },
        }).container;
        expect(
            limited.querySelector('[data-test="size-limited"]')?.textContent,
        ).toBe('A page shows at most 200 rows.');
    });

    it('marks a descending order and says what the address could not be given', () => {
        const { container } = render(ResultTable, {
            props: {
                result: result({
                    sort: [{ attribute: 'start', descending: true }],
                    stored: [{ attribute: 'start', descending: true }],
                    fallback: true,
                    omitted: ['Rooms', 'Old column'],
                    columns: [column('start', 'Start')],
                    bookings: [
                        booking(1, [{ t: 'instant', v: 1_797_786_000 }]),
                    ],
                }),
                view: { ...view, sort: 'nothing' },
                address,
                columns,
            },
        });

        expect(
            container
                .querySelector('[data-test="result-column"]')
                ?.getAttribute('aria-sort'),
        ).toBe('descending');
        expect(href(container, 'sort-column')).toBe('/lists/3?sort=start');
        expect(
            container.querySelector('[data-test="sort-fallback"]'),
        ).not.toBeNull();
        expect(
            container.querySelector('[data-test="stored-order"]'),
        ).toBeNull();
        expect(
            container.querySelector('[data-test="omitted-columns"]')
                ?.textContent,
        ).toContain('Rooms, Old column');
        expect(
            container.querySelector('[data-test="unsortable-columns"]'),
        ).toBeNull();
    });

    it('narrows the result from the first page and clears the narrowing @FR-LST-046 @FR-LST-047 @FR-LST-048 @FR-LST-049', async () => {
        const { container, rerender } = render(ResultTable, {
            props: { result: result(), view, address, columns },
        });
        const field = (test: string) =>
            container.querySelector(
                `[data-test="${test}"]`,
            ) as HTMLInputElement;

        expect(
            container.querySelector('[data-test="reset-filter"]'),
        ).toBeNull();
        await fireEvent.input(field('filter-text'), {
            target: { value: 'Chor' },
        });
        await fireEvent.change(field('filter-parish'), {
            target: { value: '2' },
        });
        await fireEvent.input(field('filter-from'), {
            target: { value: '2027-01-01' },
        });
        await fireEvent.input(field('filter-until'), {
            target: { value: '2027-01-31' },
        });
        // The setting of the view takes effect at once, without the filter.
        await openView(container);
        await fireEvent.click(inPanel('filter-past'));
        expect(visit).toHaveBeenLastCalledWith('/lists/3?past=1');
        await fireEvent.submit(field('result-filter'));
        expect(visit).toHaveBeenLastCalledWith(
            '/lists/3?past=1&q=Chor&parish=2&from=2027-01-01&until=2027-01-31',
        );

        // The fields show the view of the address, and the narrowing can be cleared.
        await rerender({
            result: result(),
            view: { ...view, q: 'Orgel', parish: 1, past: true, sort: 'title' },
            address,
            columns,
        });
        expect(field('filter-text').value).toBe('Orgel');
        expect(field('filter-parish').value).toBe('1');
        await fireEvent.click(field('reset-filter'));
        expect(visit).toHaveBeenLastCalledWith('/lists/3?sort=title');

        // Emptied fields narrow nothing.
        await fireEvent.input(field('filter-text'), { target: { value: '' } });
        await fireEvent.change(field('filter-parish'), {
            target: { value: '' },
        });
        await openView(container);
        await fireEvent.click(inPanel('filter-past'));
        await fireEvent.submit(field('result-filter'));
        expect(visit).toHaveBeenLastCalledWith('/lists/3?sort=title');
    });

    it('lets the reader choose a colour rule, which the address names unless it is the one of the list @FR-SER-016 @FR-LST-017', async () => {
        const { container, rerender } = render(ResultTable, {
            props: { result: result(), view, address, columns },
        });
        const rule = () =>
            document.body.querySelector(
                '[data-test="colour-rule"]',
            ) as HTMLSelectElement;

        await openView(container);
        // The select shows the rule of the list until the reader chooses another.
        expect(rule().value).toBe('default');
        expect([...rule().options].map((option) => option.value)).toEqual([
            'default',
            'status',
            'series_member',
        ]);
        // The rule takes effect at once, without the filter.
        await fireEvent.change(rule(), { target: { value: 'series_member' } });
        expect(visit).toHaveBeenLastCalledWith('/lists/3?colour=series_member');

        // Back on the rule of the list, the address names none.
        await rerender({
            result: result(),
            view: { ...view, colour: 'series_member' },
            address,
            columns,
        });
        await openView(container);
        expect(rule().value).toBe('series_member');
        await fireEvent.change(rule(), { target: { value: 'default' } });
        expect(visit).toHaveBeenLastCalledWith('/lists/3');

        // A rule of the list that is no longer offered stays selected and is named as such.
        await rerender({
            result: result({ storedColour: 'equipment', uncoloured: true }),
            view,
            address,
            columns,
        });
        await openView(container);
        expect(rule().value).toBe('equipment');
        expect(rule().selectedOptions[0].textContent).toContain(
            'no longer offered',
        );
    });

    it('changes the page size and goes to a page within the pages there are @FR-LST-044 @FR-LST-045', async () => {
        const { container } = render(ResultTable, {
            props: { result: result(), view, address, columns },
        });

        // Another page size starts at the first page again.
        await fireEvent.change(
            container.querySelector('[data-test="page-size"]') as HTMLElement,
            { target: { value: '25' } },
        );
        expect(visit).toHaveBeenLastCalledWith('/lists/3?size=25');
        await fireEvent.input(
            container.querySelector('[data-test="page-target"]') as HTMLElement,
            { target: { value: '3' } },
        );
        await fireEvent.submit(
            container.querySelector('[data-test="go-to-page"]') as HTMLElement,
        );
        expect(visit).toHaveBeenLastCalledWith('/lists/3?page=3');
        await fireEvent.input(
            container.querySelector('[data-test="page-target"]') as HTMLElement,
            { target: { value: '99' } },
        );
        await fireEvent.submit(
            container.querySelector('[data-test="go-to-page"]') as HTMLElement,
        );
        expect(visit).toHaveBeenLastCalledWith('/lists/3?page=3');
    });

    it('says that nothing was found, without a table and without neighbours of the only page', () => {
        const { container } = render(ResultTable, {
            props: {
                result: result({
                    total: 0,
                    pages: 1,
                    page: 1,
                    first: 0,
                    last: 0,
                    bookings: [],
                    parishes: [],
                }),
                view: { ...view, page: 1 },
                address,
                columns,
            },
        });

        expect(
            container.querySelector('[data-test="nothing-found"]'),
        ).not.toBeNull();
        expect(container.querySelector('table')).toBeNull();
        expect(
            container.querySelector('[data-test="result-range"]'),
        ).toBeNull();
        expect(
            container.querySelector('[data-test="previous-page"]'),
        ).toBeNull();
        expect(container.querySelector('[data-test="next-page"]')).toBeNull();
        expect(container.querySelector('[data-test="go-to-page"]')).toBeNull();
        expect(
            container.querySelector('[data-test="filter-parish"]'),
        ).toBeNull();
        // The narrowing stays, so that it can be widened again.
        expect(
            container.querySelector('[data-test="result-filter"]'),
        ).not.toBeNull();
    });

    it('shows nothing without a result', () => {
        const { container } = render(ResultTable, {
            props: { result: null, view, address, columns },
        });

        expect(container.textContent?.trim()).toBe('');
    });

    it('marks each booking with the colour of its value and the value beside it @FR-LST-017 @NFR-A11Y-002', async () => {
        const event = { token: 1, label: 'Event' };
        const none = { token: 0, label: 'No value' };
        const coloured = result({
            colour: {
                attribute: 'booking_kind',
                label: 'Booking kind',
                legend: [event, none],
            },
            bookings: [
                booking(1, [{ t: 'title', v: 'Adventskonzert' }], {
                    colour: event,
                }),
                booking(2, [{ t: 'title', v: 'Sperrung' }], { colour: none }),
            ],
            columns: [column('title', 'Title')],
        });
        const { container, rerender } = render(ResultTable, {
            props: { result: coloured, view, address, columns },
        });
        const markers = container.querySelectorAll(
            '[data-test="colour-cell"] [data-slot="value-marker"]',
        );
        const legend = container.querySelectorAll(
            '[data-test="colour-legend"] [data-slot="value-marker"]',
        );

        expect(
            container.querySelector('[data-test="colour-column"]')?.textContent,
        ).toBe('Colour');
        expect(
            [...markers].map((marker) => [
                marker.getAttribute('data-token'),
                marker.textContent?.trim(),
            ]),
        ).toEqual([
            ['1', 'Event'],
            ['0', 'No value'],
        ]);
        expect(
            container.querySelector('[data-test="colour-legend"]')?.textContent,
        ).toContain('Colours by Booking kind');
        expect([...legend].map((marker) => marker.textContent?.trim())).toEqual(
            ['Event', 'No value'],
        );
        expect(
            container.querySelector('[data-test="colour-unavailable"]'),
        ).toBeNull();
        await expectNoAxeViolations(container);

        // A rule the tenant no longer offers is said, and nothing is coloured (FR-LST-018).
        await rerender({
            result: result({ uncoloured: true }),
            view,
            address,
            columns,
        });
        expect(
            container.querySelector('[data-test="colour-unavailable"]'),
        ).not.toBeNull();
        expect(
            container.querySelector('[data-test="colour-column"]'),
        ).toBeNull();
        expect(
            container.querySelector('[data-test="colour-legend"]'),
        ).toBeNull();
    });

    it('names weeks and months before their first booking and asks for them with the filter @FR-LST-050', async () => {
        const separated = result({
            colour: { attribute: 'status', label: 'Status', legend: [] },
            columns: [column('start', 'Start'), column('title', 'Title')],
            bookings: [
                booking(
                    1,
                    [
                        { t: 'instant', v: 1_797_786_000 },
                        { t: 'title', v: 'Adventskonzert' },
                    ],
                    { before: ['December 2026', 'Week 51, 2026'] },
                ),
                booking(2, [
                    { t: 'instant', v: 1_797_793_200 },
                    { t: 'title', v: 'Vesper' },
                ]),
            ],
        });
        const { container, rerender } = render(ResultTable, {
            props: { result: separated, view, address, columns },
        });
        const rows = [...container.querySelectorAll('tbody tr')];

        // The separators stand before the booking and span the table; they are no bookings.
        expect(rows.map((row) => row.getAttribute('data-test'))).toEqual([
            'separator',
            'separator',
            'found-booking',
            'found-booking',
        ]);
        expect(rows[0].textContent?.trim()).toBe('December 2026');
        expect(rows[1].textContent?.trim()).toBe('Week 51, 2026');
        expect(rows[0].querySelector('td')?.getAttribute('colspan')).toBe('3');
        expect(
            container.querySelector('[data-test="colour-legend"]'),
        ).toBeNull();
        await openView(container);
        await fireEvent.click(inPanel('separate-weeks'));
        expect(visit).toHaveBeenLastCalledWith('/lists/3?sep=week');

        // The switches show the address; without a colour rule the row spans the columns alone.
        await rerender({
            result: { ...separated, colour: null },
            view: { ...view, sep: 'week,month' },
            address,
            columns,
        });
        expect(
            container.querySelector('tbody td')?.getAttribute('colspan'),
        ).toBe('2');
        await openView(container);
        await fireEvent.click(inPanel('separate-weeks'));
        expect(visit).toHaveBeenLastCalledWith('/lists/3?sep=month');
        expect(
            container.querySelector('[data-test="separators-unavailable"]'),
        ).toBeNull();

        // Ordered by something else, the result says why nothing is separated (FR-LST-056).
        await rerender({
            result: { ...separated, separable: false },
            view: { ...view, sep: 'week' },
            address,
            columns,
        });
        expect(
            container.querySelector('[data-test="separators-unavailable"]'),
        ).not.toBeNull();
        await openView(container);
        expect(
            document.body.querySelector('[data-test="separate-weeks"]'),
        ).toBeNull();
        await rerender({
            result: { ...separated, separable: false },
            view,
            address,
            columns,
        });
        expect(
            container.querySelector('[data-test="separators-unavailable"]'),
        ).toBeNull();
    });

    it('opens the micro statistic of a column over the whole result and says its scope @FR-LST-052 @FR-LST-053 @FR-LST-054', async () => {
        const counted = result({
            columns: [
                column('start', 'Start', true, true),
                column('status', 'Status', true, true),
                column('internal_remarks', 'Internal remarks', true, false),
            ],
            bookings: [
                booking(1, [
                    { t: 'instant', v: 1_797_786_000 },
                    { t: 'state', v: '' },
                    { t: 'text', v: '' },
                ]),
            ],
        });
        const { container, rerender } = render(ResultTable, {
            props: { result: counted, view, address, columns },
        });

        // The columns that may be counted are named in one menu above the table.
        expect(
            container.querySelector('[data-test="count-menu"]'),
        ).not.toBeNull();
        await fireEvent.click(
            container.querySelector('[data-test="count-menu"]') as HTMLElement,
        );
        await waitFor(() =>
            expect(
                document.body.querySelectorAll('[data-test="count-column"]'),
            ).toHaveLength(2),
        );
        const items = [
            ...document.body.querySelectorAll('[data-test="count-column"]'),
        ];

        // A column that is not counted offers no statistic; the page stays where it is.
        expect(items.map((item) => item.textContent?.trim())).toEqual([
            'Start',
            'Status',
        ]);
        await fireEvent.click(items[1] as HTMLElement);
        expect(visit).toHaveBeenLastCalledWith('/lists/3?stat=status&page=2');
        expect(container.querySelector('[data-test="statistic"]')).toBeNull();

        await rerender({
            result: {
                ...counted,
                statistic: {
                    attribute: 'start',
                    label: 'Start',
                    rows: [
                        {
                            cell: { t: 'day', v: 1_797_768_000 },
                            bookings: 3,
                            days: 2,
                        },
                        {
                            cell: { t: 'text', v: 'No value' },
                            bookings: 1,
                            days: 1,
                        },
                    ],
                },
            },
            view: { ...view, stat: 'start' },
            address,
            columns,
        });
        const statistic = container.querySelector(
            '[data-test="statistic"]',
        ) as HTMLElement;

        expect(statistic.textContent).toContain('Bookings by Start');
        expect(
            statistic.querySelector('[data-test="statistic-scope"]')
                ?.textContent,
        ).toContain('whole result of 120 bookings');
        expect(
            [...statistic.querySelectorAll('[data-test="statistic-row"]')].map(
                (row) =>
                    [...row.children].map((cell) => cell.textContent?.trim()),
            ),
        ).toEqual([
            ['20/12/2026', '3', '2'],
            ['No value', '1', '1'],
        ]);
        expect(
            [...statistic.querySelectorAll('thead th')].map((heading) =>
                heading.textContent?.trim(),
            ),
        ).toEqual(['Value', 'Bookings', 'Days with bookings']);
        expect(href(container, 'close-statistic')).toBe('/lists/3?page=2');
        await expectNoAxeViolations(container);

        // A result without bookings has nothing to count and says so.
        await rerender({
            result: {
                ...counted,
                total: 0,
                bookings: [],
                statistic: { attribute: 'start', label: 'Start', rows: [] },
            },
            view: { ...view, stat: 'start' },
            address,
            columns,
        });
        expect(
            container.querySelector('[data-test="statistic-empty"]'),
        ).not.toBeNull();
        expect(
            container.querySelector('[data-test="statistic-row"]'),
        ).toBeNull();
    });
});
