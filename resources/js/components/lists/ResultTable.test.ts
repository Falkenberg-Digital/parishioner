import { page as inertia, router } from '@inertiajs/svelte';
import { fireEvent, render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import ResultTable from './ResultTable.svelte';

const visit = vi.spyOn(router, 'visit').mockImplementation(() => undefined);

const props = inertia.props as Record<string, unknown>;

const booking = (
    id: number,
    title: string,
    more: Record<string, unknown> = {},
) => ({
    id,
    kind: 'event',
    title,
    start: 1_797_786_000,
    end: 1_797_793_200,
    status: 'planned',
    rentalStatus: null,
    rooms: ['STM-SAAL'],
    ...more,
});

const address = (page: number, size: number) =>
    `/lists/3?page=${page}&size=${size}`;

describe('ResultTable @FR-SRC-018 @FR-SRC-019', () => {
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

    it('shows the count, the bookings of the page and the way to the pages beside it', async () => {
        const { container } = render(ResultTable, {
            props: {
                result: {
                    total: 120,
                    pages: 3,
                    bookings: [
                        booking(1, 'Adventskonzert'),
                        booking(2, 'Sperrung', {
                            kind: 'blocked_period',
                            status: null,
                            rooms: [],
                        }),
                    ],
                },
                page: 2,
                size: 50,
                sizes: [25, 50],
                address,
            },
        });
        const rows = container.querySelectorAll('[data-test="found-booking"]');

        expect(
            container.querySelector('[data-test="search-count"]')?.textContent,
        ).toContain('120');
        expect(rows).toHaveLength(2);
        expect(rows[0].textContent).toContain('Adventskonzert');
        expect(rows[0].textContent).toContain('Planned');
        expect(rows[0].textContent).toContain('STM-SAAL');
        expect(rows[0].querySelector('a')?.getAttribute('href')).toMatch(
            /\/bookings\/1$/,
        );
        expect(rows[1].querySelector('[data-slot="status-badge"]')).toBeNull();
        expect(
            container
                .querySelector('[data-test="previous-page"]')
                ?.getAttribute('href'),
        ).toContain('/lists/3?page=1&size=50');
        expect(
            container
                .querySelector('[data-test="next-page"]')
                ?.getAttribute('href'),
        ).toContain('/lists/3?page=3&size=50');
        expect(
            container.querySelector('[data-test="page-of"]')?.textContent,
        ).toContain('2');
        await expectNoAxeViolations(container);

        // Another page size starts at the first page again.
        await fireEvent.change(
            container.querySelector('[data-test="page-size"]') as HTMLElement,
            { target: { value: '25' } },
        );
        expect(visit).toHaveBeenCalledWith('/lists/3?page=1&size=25');
    });

    it('says that nothing was found, without a table and without neighbours of the only page', () => {
        const { container } = render(ResultTable, {
            props: {
                result: { total: 0, pages: 1, bookings: [] },
                page: 1,
                size: 50,
                sizes: [50],
                address,
            },
        });

        expect(
            container.querySelector('[data-test="nothing-found"]'),
        ).not.toBeNull();
        expect(container.querySelector('table')).toBeNull();
        expect(
            container.querySelector('[data-test="previous-page"]'),
        ).toBeNull();
        expect(container.querySelector('[data-test="next-page"]')).toBeNull();
    });

    it('shows nothing without a result', () => {
        const { container } = render(ResultTable, {
            props: { result: null, page: 1, size: 50, sizes: [50], address },
        });

        expect(container.textContent?.trim()).toBe('');
    });
});
