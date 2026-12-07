import { page as inertia, router } from '@inertiajs/svelte';
import { fireEvent, render } from '@testing-library/svelte';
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
    cols: '',
    sizes: [25, 50],
};

const column = (attribute: string, label: string, sortable = true) => ({
    attribute,
    label,
    width: 'medium',
    sortable,
});

const booking = (
    id: number,
    cells: Cell[],
    more: Record<string, unknown> = {},
) => ({
    id,
    kind: 'event',
    status: 'planned',
    rentalStatus: null,
    past: false,
    cancelled: false,
    cells,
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
    sort: [{ attribute: 'start', descending: false }],
    stored: [{ attribute: 'start', descending: false }],
    fallback: false,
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

// A link is written in full; the test reads what follows the origin.
const href = (container: HTMLElement, test: string, position = 0) =>
    (
        container
            .querySelectorAll(`[data-test="${test}"]`)
            [position]?.getAttribute('href') ?? ''
    ).replace(/^https?:\/\/[^/]+/, '');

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
            props: { result: result(), view, address },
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
        expect(rows[0].querySelector('a')?.getAttribute('href')).toMatch(
            /\/bookings\/1$/,
        );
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

    it('sorts by a column heading and names the columns without sorting @FR-LST-043', () => {
        const { container } = render(ResultTable, {
            props: {
                result: result({
                    sort: [{ attribute: 'title', descending: false }],
                }),
                view: { ...view, sort: 'title' },
                address,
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
            props: { result: result(), view, address },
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
        await fireEvent.click(field('filter-past'));
        await fireEvent.submit(field('result-filter'));
        expect(visit).toHaveBeenCalledWith(
            '/lists/3?past=1&q=Chor&parish=2&from=2027-01-01&until=2027-01-31',
        );

        // The fields show the view of the address, and the narrowing can be cleared.
        await rerender({
            result: result(),
            view: { ...view, q: 'Orgel', parish: 1, past: true, sort: 'title' },
            address,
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
        await fireEvent.click(field('filter-past'));
        await fireEvent.submit(field('result-filter'));
        expect(visit).toHaveBeenLastCalledWith('/lists/3?sort=title');
    });

    it('changes the page size and goes to a page within the pages there are @FR-LST-044 @FR-LST-045', async () => {
        const { container } = render(ResultTable, {
            props: { result: result(), view, address },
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
            props: { result: null, view, address },
        });

        expect(container.textContent?.trim()).toBe('');
    });
});
