<script lang="ts">
    // The result view (ADR-0080 items 5 to 8): the count, one page of bookings in the columns of
    // the list, the order chosen by a column heading, the narrowing and the way to the other
    // pages. Every change is a visit to the address that names it.
    import { Link, router } from '@inertiajs/svelte';
    import { Button } from '@/components/ui/button';
    import { ArrowDown, ArrowUp } from '@/components/ui/icon';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { approvalState, bookingState } from '@/lib/bookings';
    import type { RentalStatus } from '@/lib/bookings';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { narrowed, nextSort, pageWithin, sortedBy, unnarrowed } from '@/lib/results';
    import type { Cell, ResultColumn, Sort, ViewState } from '@/lib/results';
    import type { Choice } from '@/lib/search';
    import { show } from '@/routes/bookings';

    type Found = {
        id: number;
        kind: string;
        status: string | null;
        rentalStatus: RentalStatus | null;
        past: boolean;
        cancelled: boolean;
        cells: Cell[];
    };

    let {
        result,
        view,
        address,
    }: {
        result: {
            total: number;
            pages: number;
            page: number;
            first: number;
            last: number;
            columns: ResultColumn[];
            /** The headings of the stored columns that are no longer offered. */
            omitted: string[];
            sort: Sort[];
            stored: Sort[];
            /** Whether the address asked for an order the result does not offer. */
            fallback: boolean;
            parishes: Choice[];
            bookings: Found[];
        } | null;
        view: ViewState;
        /** The address of this result looked at another way. */
        address: (view: ViewState) => string;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const widths: Record<string, string> = { narrow: 'min-w-24', medium: 'min-w-40', wide: 'min-w-64' };

    let text = $state('');
    let parish = $state('');
    let from = $state('');
    let until = $state('');
    let past = $state(false);
    let target = $state('');
    // The fields show the view of the address, again after every visit.
    $effect.pre(() => {
        text = view.q;
        parish = view.parish === null ? '' : String(view.parish);
        from = view.from ?? '';
        until = view.until ?? '';
        past = view.past;
        target = '';
    });

    const unsortable = $derived((result?.columns ?? []).filter((column) => !column.sortable).map((column) => column.label));

    function narrow(event: SubmitEvent) {
        event.preventDefault();
        router.visit(
            address({
                ...view,
                q: text,
                parish: parish === '' ? null : Number(parish),
                from: from === '' ? null : from,
                until: until === '' ? null : until,
                past,
                page: 1,
            }),
        );
    }

    function go(event: SubmitEvent) {
        event.preventDefault();
        router.visit(address({ ...view, page: pageWithin(Number(target), result?.pages ?? 1) }));
    }
</script>

{#if result !== null}
    <form class="flex flex-wrap items-end gap-3 rounded-lg border border-border p-3" aria-label={t('lists.filter.title')} onsubmit={narrow} data-test="result-filter">
        <div class="grid gap-1">
            <Label for="filter-text">{t('lists.filter.text')}</Label>
            <Input id="filter-text" type="search" bind:value={text} maxlength={200} autocomplete="off" class="w-48 max-w-full" data-test="filter-text" />
        </div>
        {#if result.parishes.length > 0}
            <div class="grid gap-1">
                <Label for="filter-parish">{t('lists.filter.parish')}</Label>
                <select id="filter-parish" class={field} bind:value={parish} data-test="filter-parish">
                    <option value="">{t('lists.filter.parish.all')}</option>
                    {#each result.parishes as offered (offered.value)}
                        <option value={String(offered.value)}>{offered.label}</option>
                    {/each}
                </select>
            </div>
        {/if}
        <div class="grid gap-1">
            <Label for="filter-from">{t('lists.filter.from')}</Label>
            <Input id="filter-from" type="date" bind:value={from} class="w-40" data-test="filter-from" />
        </div>
        <div class="grid gap-1">
            <Label for="filter-until">{t('lists.filter.until')}</Label>
            <Input id="filter-until" type="date" bind:value={until} class="w-40" data-test="filter-until" />
        </div>
        <label class="flex h-9 items-center gap-2 text-sm">
            {t('lists.filter.past')}
            <Switch bind:checked={past} data-test="filter-past" />
        </label>
        <Button type="submit" variant="outline" data-test="apply-filter">{t('lists.filter.apply')}</Button>
        {#if narrowed(view)}
            <Button type="button" variant="ghost" onclick={() => router.visit(address(unnarrowed(view)))} data-test="reset-filter">
                {t('lists.filter.reset')}
            </Button>
        {/if}
    </form>

    {#if view.sort !== '' && !result.fallback}
        <p class="text-sm">
            <Link href={address({ ...view, sort: '', page: 1 })} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="stored-order">
                {t('lists.result.stored_order')}
            </Link>
        </p>
    {/if}
    {#if result.fallback}
        <p role="status" class="text-sm text-muted-foreground" data-test="sort-fallback">{t('lists.result.fallback')}</p>
    {/if}
    {#if result.omitted.length > 0}
        <p role="status" class="text-sm text-muted-foreground" data-test="omitted-columns">
            {t('lists.result.omitted', { columns: result.omitted.join(', ') })}
        </p>
    {/if}

    <p class="text-sm" aria-live="polite" data-test="search-count">
        {t('search.count', { count: result.total })}
        {#if result.total > 0}
            <span class="text-muted-foreground" data-test="result-range">
                {t('lists.result.range', { first: result.first, last: result.last })}
            </span>
        {/if}
    </p>
    {#if result.total === 0}
        <p class="text-sm text-muted-foreground" data-test="nothing-found">{t('search.nothing')}</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{t('search.result.title')}</caption>
                <thead class="border-b border-border">
                    <tr>
                        {#each result.columns as column, position (position)}
                            {@const sorted = sortedBy(result.sort, column.attribute)}
                            <th scope="col" class="py-2 pr-4 align-bottom font-medium {widths[column.width] ?? ''}" aria-sort={column.sortable ? sorted : undefined} data-test="result-column">
                                {#if column.sortable}
                                    <Link
                                        href={address({ ...view, sort: nextSort(result.sort, result.stored, column.attribute), page: 1 })}
                                        class="inline-flex min-h-6 items-center gap-1 underline-offset-4 hover:underline"
                                        aria-label={t('lists.result.sort_by', { column: column.label })}
                                        data-test="sort-column"
                                    >
                                        {column.label}
                                        {#if sorted === 'ascending'}
                                            <ArrowUp class="size-4" aria-hidden="true" />
                                        {:else if sorted === 'descending'}
                                            <ArrowDown class="size-4" aria-hidden="true" />
                                        {/if}
                                    </Link>
                                {:else}
                                    {column.label}
                                {/if}
                            </th>
                        {/each}
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each result.bookings as booking (booking.id)}
                        {@const state = bookingState(booking, t)}
                        <tr data-test="found-booking">
                            {#each booking.cells as cell, position (position)}
                                <td class="py-2 pr-4 align-top" data-test="result-cell">
                                    {#if cell.t === 'instant'}
                                        <span class="whitespace-nowrap">{formatDateTime(Number(cell.v), formatting())}</span>
                                    {:else if cell.t === 'title'}
                                        <Link href={show(booking.id)} class="inline-flex min-h-6 items-center font-medium underline underline-offset-4" data-test="open-booking">
                                            {cell.v}
                                        </Link>
                                        {#if booking.cancelled}
                                            <span class="text-muted-foreground" data-test="label-cancelled">{t('lists.result.cancelled')}</span>
                                        {/if}
                                        {#if booking.past}
                                            <span class="text-muted-foreground" data-test="label-past">{t('lists.result.past')}</span>
                                        {/if}
                                    {:else if cell.t === 'state'}
                                        {#if state !== null}
                                            <StatusBadge label={state.text} tone={state.tone} />
                                        {/if}
                                    {:else if cell.t === 'approval'}
                                        {@const approval = approvalState(String(cell.v))}
                                        <StatusBadge label={t(approval.label)} tone={approval.tone} />
                                    {:else}
                                        {cell.v}
                                    {/if}
                                </td>
                            {/each}
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
        {#if unsortable.length > 0}
            <p class="text-sm text-muted-foreground" data-test="unsortable-columns">{t('lists.result.unsortable', { columns: unsortable.join(', ') })}</p>
        {/if}
    {/if}
    <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
        <div class="flex items-center gap-2">
            <label for="page-size">{t('search.page_size')}</label>
            <select
                id="page-size"
                class={field}
                value={String(view.size)}
                onchange={(event) => router.visit(address({ ...view, page: 1, size: Number(event.currentTarget.value) }))}
                data-test="page-size"
            >
                {#each view.sizes as offered (offered)}
                    <option value={String(offered)}>{offered}</option>
                {/each}
            </select>
        </div>
        <nav class="flex flex-wrap items-center gap-4" aria-label={t('search.pagination')}>
            {#if result.page > 1}
                <Link href={address({ ...view, page: result.page - 1 })} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="previous-page">
                    {t('search.page.previous')}
                </Link>
            {/if}
            <span data-test="page-of">{t('search.page.of', { page: result.page, pages: result.pages })}</span>
            {#if result.page < result.pages}
                <Link href={address({ ...view, page: result.page + 1 })} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="next-page">
                    {t('search.page.next')}
                </Link>
            {/if}
            {#if result.pages > 1}
                <form class="flex items-center gap-2" onsubmit={go} data-test="go-to-page">
                    <label for="page-target">{t('lists.result.go_to')}</label>
                    <Input id="page-target" type="number" min={1} max={result.pages} bind:value={target} required class="w-20" data-test="page-target" />
                    <Button type="submit" variant="outline" size="sm">{t('lists.result.go')}</Button>
                </form>
            {/if}
        </nav>
    </div>
{/if}
