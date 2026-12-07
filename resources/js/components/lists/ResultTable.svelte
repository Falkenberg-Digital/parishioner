<script lang="ts">
    // The plain result of an evaluation (ADR-0078 item 10): the count, one page of bookings and the
    // way to the other pages. The ad-hoc search and a saved list show it until the result view.
    import { Link, router } from '@inertiajs/svelte';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { bookingState } from '@/lib/bookings';
    import type { RentalStatus } from '@/lib/bookings';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/bookings';

    type Found = {
        id: number;
        kind: string;
        title: string;
        start: number;
        end: number;
        status: string | null;
        rentalStatus: RentalStatus | null;
        rooms: string[];
    };

    let {
        result,
        page,
        size,
        sizes,
        address,
    }: {
        result: { total: number; pages: number; bookings: Found[] } | null;
        page: number;
        size: number;
        sizes: number[];
        /** The address of a page of this result at a page size. */
        address: (page: number, size: number) => string;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

{#if result !== null}
    <p class="text-sm" aria-live="polite" data-test="search-count">
        {t('search.count', { count: result.total })}
    </p>
    {#if result.total === 0}
        <p class="text-sm text-muted-foreground" data-test="nothing-found">{t('search.nothing')}</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{t('search.result.title')}</caption>
                <thead class="border-b border-border">
                    <tr>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.start')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.title')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.kind')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.state')}</th>
                        <th scope="col" class="py-2 font-medium">{t('bookings.field.rooms')}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each result.bookings as booking (booking.id)}
                        {@const state = bookingState(booking, t)}
                        <tr data-test="found-booking">
                            <td class="py-2 pr-4 whitespace-nowrap">{formatDateTime(booking.start, formatting())}</td>
                            <td class="py-2 pr-4">
                                <Link href={show(booking.id)} class="inline-flex min-h-6 items-center font-medium underline underline-offset-4">
                                    {booking.title}
                                </Link>
                            </td>
                            <td class="py-2 pr-4">{t(`bookings.kind.${booking.kind}`)}</td>
                            <td class="py-2 pr-4">
                                {#if state !== null}
                                    <StatusBadge label={state.text} tone={state.tone} />
                                {/if}
                            </td>
                            <td class="py-2 font-mono">{booking.rooms.join(', ')}</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
    <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
        <div class="flex items-center gap-2">
            <label for="page-size">{t('search.page_size')}</label>
            <select
                id="page-size"
                class={field}
                value={String(size)}
                onchange={(event) => router.visit(address(1, Number(event.currentTarget.value)))}
                data-test="page-size"
            >
                {#each sizes as offered (offered)}
                    <option value={String(offered)}>{offered}</option>
                {/each}
            </select>
        </div>
        <nav class="flex items-center gap-4" aria-label={t('search.pagination')}>
            {#if page > 1}
                <Link href={address(page - 1, size)} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="previous-page">
                    {t('search.page.previous')}
                </Link>
            {/if}
            <span data-test="page-of">{t('search.page.of', { page, pages: result.pages })}</span>
            {#if page < result.pages}
                <Link href={address(page + 1, size)} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="next-page">
                    {t('search.page.next')}
                </Link>
            {/if}
        </nav>
    </div>
{/if}
