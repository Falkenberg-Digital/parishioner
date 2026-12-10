<script lang="ts">
    // The result view (ADR-0080 items 5 to 8): the count, one page of bookings in the columns of
    // the list, the order chosen by a column heading, the narrowing and the way to the other
    // pages. Every change is a visit to the address that names it.
    import { Link, router } from '@inertiajs/svelte';
    import ColumnPicker from '@/components/lists/ColumnPicker.svelte';
    import { Button } from '@/components/ui/button';
    import {
        DropdownMenu,
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuTrigger,
    } from '@/components/ui/dropdown-menu';
    import { ArrowDown, ArrowUp, ChevronDown, Search, Sigma, SlidersHorizontal } from '@/components/ui/icon';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { approvalState, bookingState } from '@/lib/bookings';
    import type { RentalStatus } from '@/lib/bookings';
    import { formatDate, formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { narrowed, nextSort, pageWithin, separators, sortedBy, unnarrowed } from '@/lib/results';
    import type { Cell, Colour, ResultColumn, Sort, ViewState } from '@/lib/results';
    import type { Choice } from '@/lib/search';
    import { cn } from '@/lib/utils';
    import { availability, duplicate, show } from '@/routes/bookings';
    import { show as showPerson } from '@/routes/people';
    import { show as showSeries } from '@/routes/series';

    type Found = {
        id: number;
        title: string;
        kind: string;
        status: string | null;
        rentalStatus: RentalStatus | null;
        past: boolean;
        cancelled: boolean;
        cells: Cell[];
        /** The colour of the booking by the rule of the list; null when the rule is not offered. */
        colour: Colour | null;
        /** The months and weeks named before the booking. */
        before: string[];
        /** Whether the booking has rooms or equipment, whose availability a row leads to. */
        resources: boolean;
        /** The series the booking belongs to. */
        series: number | null;
        /** Whether the reader may create a booking of this kind, and so duplicate this one. */
        duplicable: boolean;
    };

    let {
        result,
        view,
        address,
        columns,
        feeds = null,
        exports = null,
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
            /** The columns a reader may choose for themselves, whether these are theirs, and how many a result may have. */
            choosable: { name: string; label: string }[];
            personal: boolean;
            columnLimit: number;
            sort: Sort[];
            stored: Sort[];
            /** Whether the address asked for an order the result does not offer. */
            fallback: boolean;
            /** Whether the result is ordered by start, so that weeks and months can be named. */
            separable: boolean;
            colour: { attribute: string; label: string; legend: Colour[] } | null;
            /** Whether the list names a colour rule that is no longer offered. */
            uncoloured: boolean;
            /** The colour rules a reader may choose, and the one of the list. */
            colours: { name: string; label: string }[];
            storedColour: string;
            /** The micro statistic of the column that was asked for. */
            statistic: { attribute: string; label: string; rows: { cell: Cell; bookings: number; days: number }[] } | null;
            parishes: Choice[];
            bookings: Found[];
        } | null;
        view: ViewState;
        /** The address of this result looked at another way. */
        address: (view: ViewState) => string;
        /** Keeps the reader's own columns of this result; null takes them back. */
        columns: (names: string[] | null) => void;
        /** The address of the calendar feeds of a saved list; null where the result is no saved list. */
        feeds?: string | null;
        /** The address of the file export of a saved list as it is looked at; null where the result is no saved list. */
        exports?: string | null;
    } = $props();

    const field = 'h-8 rounded-md border border-input bg-background px-3 text-sm';
    const widths: Record<string, string> = { narrow: 'min-w-24', medium: 'min-w-40', wide: 'min-w-64' };

    let text = $state('');
    let parish = $state('');
    let from = $state('');
    let until = $state('');
    let past = $state(false);
    let target = $state('');
    let weeks = $state(false);
    let months = $state(false);
    let rule = $state('');
    // The fields show the view of the address, again after every visit.
    $effect.pre(() => {
        text = view.q;
        parish = view.parish === null ? '' : String(view.parish);
        from = view.from ?? '';
        until = view.until ?? '';
        past = view.past;
        target = '';
        weeks = view.sep.split(',').includes('week');
        months = view.sep.split(',').includes('month');
        rule = view.colour === '' ? (result?.storedColour ?? '') : view.colour;
    });

    // A row leads to the availability of its resources and to its series, where it has them (FR-LST-058, FR-LST-059).
    const leading = $derived((result?.bookings ?? []).some((booking) => booking.resources || booking.series !== null || booking.duplicable));
    const unsortable = $derived((result?.columns ?? []).filter((column) => !column.sortable).map((column) => column.label));
    // The columns that may be counted; they are counted from one menu above the table.
    const counted = $derived((result?.columns ?? []).filter((column) => column.counted));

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
                sep: separators(weeks, months),
                // The rule of the list is not written into the address.
                colour: rule === (result?.storedColour ?? '') ? '' : rule,
                page: 1,
            }),
        );
    }

    function go(event: SubmitEvent) {
        event.preventDefault();
        router.visit(address({ ...view, page: pageWithin(Number(target), result?.pages ?? 1) }));
    }

    /**
     * The settings that change how the result looks take effect at once: the address keeps the
     * narrowing that is applied and names the new setting.
     */
    function look() {
        router.visit(
            address({
                ...view,
                past,
                sep: separators(weeks, months),
                // The rule of the list is not written into the address.
                colour: rule === (result?.storedColour ?? '') ? '' : rule,
                page: 1,
            }),
        );
    }

    /** A setting of the view changes at once, without the filter. */
    function toggle(setting: 'past' | 'weeks' | 'months') {
        if (setting === 'past') {
            past = !past;
        }
        if (setting === 'weeks') {
            weeks = !weeks;
        }
        if (setting === 'months') {
            months = !months;
        }
        look();
    }

    /** The colour rule of the list changes at once, without the filter. */
    function chooseRule(event: Event & { currentTarget: HTMLSelectElement }) {
        rule = event.currentTarget.value;
        look();
    }
</script>

{#if result !== null}
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-border px-3 py-2" data-test="result-toolbar">
        <form class="contents print:hidden" aria-label={t('lists.filter.title')} onsubmit={narrow} data-test="result-filter">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                <Input
                    id="filter-text"
                    type="search"
                    bind:value={text}
                    maxlength={200}
                    autocomplete="off"
                    placeholder={t('lists.filter.text')}
                    aria-label={t('lists.filter.text')}
                    class="h-8 w-44 max-w-full pl-8"
                    data-test="filter-text"
                />
            </div>
            {#if result.parishes.length > 0}
                <select id="filter-parish" class={field} aria-label={t('lists.filter.parish')} bind:value={parish} data-test="filter-parish">
                    <option value="">{t('lists.filter.parish.all')}</option>
                    {#each result.parishes as offered (offered.value)}
                        <option value={String(offered.value)}>{offered.label}</option>
                    {/each}
                </select>
            {/if}
            <label class="flex items-center gap-1 text-sm">
                {t('lists.filter.from')}
                <Input id="filter-from" type="date" bind:value={from} class="h-8 w-36" data-test="filter-from" />
            </label>
            <label class="flex items-center gap-1 text-sm">
                {t('lists.filter.until')}
                <Input id="filter-until" type="date" bind:value={until} class="h-8 w-36" data-test="filter-until" />
            </label>
            <Button type="submit" variant="outline" size="sm" data-test="apply-filter">{t('lists.filter.apply')}</Button>
            {#if narrowed(view)}
                <Button type="button" variant="ghost" size="sm" onclick={() => router.visit(address(unnarrowed(view)))} data-test="reset-filter">
                    {t('lists.filter.reset')}
                </Button>
            {/if}
        </form>
        <!-- The settings that change how the result looks, not what it finds; they take effect at once. -->
        <Popover>
            <PopoverTrigger asChild>
                {#snippet children(props)}
                    <Button {...props} variant="outline" size="sm" class="print:hidden" data-test="view-options">
                        <SlidersHorizontal class="size-3.5" aria-hidden="true" />
                        {t('lists.view')}
                        <ChevronDown class="size-3.5" aria-hidden="true" />
                    </Button>
                {/snippet}
            </PopoverTrigger>
            <PopoverContent class="w-72" label={t('lists.view')}>
                <div class="grid grid-cols-[minmax(0,1fr)] gap-2">
                    <label class="flex min-h-8 items-center justify-between gap-2">
                        {t('lists.filter.past')}
                        <Switch checked={past} onclick={() => toggle('past')} data-test="filter-past" />
                    </label>
                    {#if result.separable}
                        <label class="flex min-h-8 items-center justify-between gap-2">
                            {t('lists.separator.weeks')}
                            <Switch checked={weeks} onclick={() => toggle('weeks')} data-test="separate-weeks" />
                        </label>
                        <label class="flex min-h-8 items-center justify-between gap-2">
                            {t('lists.separator.months')}
                            <Switch checked={months} onclick={() => toggle('months')} data-test="separate-months" />
                        </label>
                    {/if}
                    <div class="grid gap-1">
                        <Label for="colour-rule">{t('lists.colour.rule')}</Label>
                        <select id="colour-rule" class={cn(field, 'w-full min-w-0')} bind:value={rule} onchange={chooseRule} data-test="colour-rule">
                            {#each result.colours as offered (offered.name)}
                                <option value={offered.name}>{offered.label}</option>
                            {/each}
                            {#if !result.colours.some((offered) => offered.name === rule)}
                                <option value={rule}>{t('lists.colour.unavailable_rule')}</option>
                            {/if}
                        </select>
                    </div>
                </div>
            </PopoverContent>
        </Popover>
        <p class="ml-auto text-sm" aria-live="polite" data-test="search-count">
            {t('search.count', { count: result.total })}
            {#if result.total > 0}
                <span class="text-muted-foreground" data-test="result-range">
                    {t('lists.result.range', { first: result.first, last: result.last })}
                </span>
            {/if}
        </p>
        {#if counted.length > 0}
            <!-- The micro statistic of a column is asked for from one menu, so that the headings stay on one line. -->
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    {#snippet children(props)}
                        <Button {...props} variant="outline" size="sm" class="print:hidden" data-test="count-menu">
                            <Sigma class="size-3.5" aria-hidden="true" />
                            {t('lists.statistic.menu')}
                        </Button>
                    {/snippet}
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {#each counted as column (column.attribute)}
                        <DropdownMenuItem onSelect={() => router.visit(address({ ...view, stat: column.attribute }))} data-test="count-column">
                            {column.label}
                        </DropdownMenuItem>
                    {/each}
                </DropdownMenuContent>
            </DropdownMenu>
        {/if}
        <div class="print:hidden">
            <ColumnPicker offered={result.choosable} shown={result.columns.map((column) => column.attribute)} personal={result.personal} max={result.columnLimit} onapply={columns} />
        </div>
    </div>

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

    {#if view.sep !== '' && !result.separable}
        <p role="status" class="text-sm text-muted-foreground" data-test="separators-unavailable">{t('lists.separator.unavailable')}</p>
    {/if}
    {#if result.uncoloured}
        <p role="status" class="text-sm text-muted-foreground" data-test="colour-unavailable">{t('lists.colour.unavailable')}</p>
    {/if}

    {#if result.total === 0}
        <p class="text-sm text-muted-foreground" data-test="nothing-found">{t('search.nothing')}</p>
    {:else}
        <!-- On paper the table shows every column and repeats its headings on each page (NFR-A11Y-012). -->
        <div class="overflow-x-auto print:overflow-visible">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{t('search.result.title')}</caption>
                <thead class="border-b border-border print:table-header-group">
                    <tr>
                        {#if result.colour !== null}
                            <th scope="col" class="py-2 pr-4 align-bottom font-medium" data-test="colour-column">{t('lists.colour.column')}</th>
                        {/if}
                        {#each result.columns as column, position (position)}
                            {@const sorted = sortedBy(result.sort, column.attribute)}
                            <th scope="col" class="py-2 pr-4 align-bottom font-medium {widths[column.width] ?? ''}" aria-sort={column.sortable ? sorted : undefined} data-test="result-column">
                                <div class="flex flex-wrap items-baseline gap-x-2">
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
                                </div>
                            </th>
                        {/each}
                        {#if leading}
                            <th scope="col" class="py-2 align-bottom font-medium print:hidden" data-test="actions-column">{t('lists.result.actions')}</th>
                        {/if}
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each result.bookings as booking (booking.id)}
                        {@const state = bookingState(booking, t)}
                        <!-- The title, or else the first cell, heads its row, so that a cell is announced with its booking (NFR-A11Y-007). -->
                        {@const leader = Math.max(0, booking.cells.findIndex((held) => held.t === 'title'))}
                        {#each booking.before as named (named)}
                            <tr data-test="separator">
                                <td colspan={result.columns.length + (result.colour === null ? 0 : 1) + (leading ? 1 : 0)} class="bg-muted px-2 py-1 text-xs font-medium">
                                    {named}
                                </td>
                            </tr>
                        {/each}
                        <tr data-test="found-booking">
                            {#if result.colour !== null}
                                <td class="py-2 pr-4 align-top" data-test="colour-cell">
                                    {#if booking.colour !== null}
                                        <ValueMarker label={booking.colour.label} token={booking.colour.token} />
                                    {/if}
                                </td>
                            {/if}
                            {#each booking.cells as cell, position (position)}
                                {@const heads = position === leader}
                                <svelte:element this={heads ? 'th' : 'td'} scope={heads ? 'row' : undefined} class="py-2 pr-4 align-top font-normal" data-test="result-cell">
                                    {#if cell.t === 'instant'}
                                        <span class="whitespace-nowrap">{formatDateTime(Number(cell.v), formatting())}</span>
                                    {:else if cell.t === 'title'}
                                        <Link
                                            href={show(booking.id, { query: { from: address(view) } })}
                                            class="inline-flex min-h-6 items-center font-medium underline underline-offset-4"
                                            data-test="open-booking"
                                        >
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
                                    {:else if cell.t === 'badges'}
                                        <span class="flex flex-wrap gap-1">
                                            {#each cell.badges ?? [] as badge (badge.label)}
                                                <StatusBadge label={badge.label} tone={badge.tone} />
                                            {/each}
                                        </span>
                                    {:else if cell.people !== undefined && cell.people.length > 0}
                                        {#each cell.people as person, index (person.id)}
                                            {#if index > 0}, {/if}<Link
                                                href={showPerson(person.id, { query: { from: address(view) } })}
                                                class="underline-offset-4 hover:underline"
                                                data-test="open-person">{person.name}</Link
                                            >{#if person.note !== undefined && person.note !== ''}{' '}({person.note}){/if}
                                        {/each}
                                    {:else}
                                        {cell.v}
                                    {/if}
                                </svelte:element>
                            {/each}
                            {#if leading}
                                <td class="py-2 align-top whitespace-nowrap print:hidden" data-test="row-actions">
                                    {#if booking.resources}
                                        <Link
                                            href={availability(booking.id)}
                                            class="mr-3 inline-flex min-h-6 items-center underline underline-offset-4"
                                            aria-label={t('lists.result.availability_of', { title: booking.title })}
                                            data-test="row-availability"
                                        >
                                            {t('lists.result.availability')}
                                        </Link>
                                    {/if}
                                    {#if booking.series !== null}
                                        <Link
                                            href={showSeries(booking.series)}
                                            class="mr-3 inline-flex min-h-6 items-center underline underline-offset-4"
                                            aria-label={t('lists.result.series_of', { title: booking.title })}
                                            data-test="row-series"
                                        >
                                            {t('lists.result.series')}
                                        </Link>
                                    {/if}
                                    {#if booking.duplicable}
                                        <Link
                                            href={duplicate(booking.id)}
                                            class="inline-flex min-h-6 items-center underline underline-offset-4"
                                            aria-label={t('lists.result.duplicate_of', { title: booking.title })}
                                            data-test="duplicate-row"
                                        >
                                            {t('bookings.duplicate.action')}
                                        </Link>
                                    {/if}
                                </td>
                            {/if}
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
        {#if result.colour !== null && result.colour.legend.length > 0}
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm" data-test="colour-legend">
                <span id="colour-legend-title" class="text-muted-foreground">{t('lists.colour.legend', { attribute: result.colour.label })}</span>
                <ul class="flex flex-wrap gap-x-4 gap-y-1" aria-labelledby="colour-legend-title">
                    {#each result.colour.legend as entry (entry.token + entry.label)}
                        <li><ValueMarker label={entry.label} token={entry.token} /></li>
                    {/each}
                </ul>
            </div>
        {/if}
        {#if unsortable.length > 0}
            <p class="text-sm text-muted-foreground" data-test="unsortable-columns">{t('lists.result.unsortable', { columns: unsortable.join(', ') })}</p>
        {/if}
    {/if}
    {#if result.statistic !== null}
        <section class="space-y-2 rounded-lg border border-border p-3" aria-labelledby="statistic-title" data-test="statistic">
            <p id="statistic-title" class="text-sm font-medium">{t('lists.statistic.title', { column: result.statistic.label })}</p>
            <!-- The scope is said, so that the numbers are not read as those of the page (FR-LST-054). -->
            <p class="text-sm text-muted-foreground" data-test="statistic-scope">{t('lists.statistic.scope', { total: result.total })}</p>
            {#if result.statistic.rows.length === 0}
                <p class="text-sm text-muted-foreground" data-test="statistic-empty">{t('lists.statistic.empty')}</p>
            {:else}
                <table class="text-left text-sm">
                    <thead class="border-b border-border">
                        <tr>
                            <th scope="col" class="py-1 pr-6 font-medium">{t('lists.statistic.value')}</th>
                            <th scope="col" class="py-1 pr-6 text-right font-medium">{t('lists.statistic.bookings')}</th>
                            <th scope="col" class="py-1 text-right font-medium">{t('lists.statistic.days')}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        {#each result.statistic.rows as row, position (position)}
                            <tr data-test="statistic-row">
                                <th scope="row" class="max-w-96 truncate py-1 pr-6 font-normal">
                                    {row.cell.t === 'day' ? formatDate(Number(row.cell.v), formatting()) : row.cell.v}
                                </th>
                                <td class="py-1 pr-6 text-right tabular-nums">{row.bookings}</td>
                                <td class="py-1 text-right tabular-nums">{row.days}</td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            {/if}
            <p class="text-sm">
                <Link href={address({ ...view, stat: '' })} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="close-statistic">
                    {t('lists.statistic.close')}
                </Link>
            </p>
        </section>
    {/if}
    <!-- A search is no saved list: its export is named, not shown as a dead control (FR-LST-056, FR-LST-061). -->
    {#if exports}
        <p class="text-sm print:hidden">
            <Link href={exports} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="export-list">{t('exports.open')}</Link>
        </p>
    {:else}
        <p class="text-sm text-muted-foreground print:hidden" data-test="export-unavailable">{t('lists.result.export_unavailable')}</p>
    {/if}
    {#if feeds}
        <p class="text-sm print:hidden">
            <Link href={feeds} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="subscribe-list">{t('feeds.subscribe_list')}</Link>
        </p>
    {/if}
    {#if view.limited}
        <p class="text-sm" role="status" data-test="size-limited">{t('lists.result.size_limited', { size: view.size })}</p>
    {/if}
    <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
        <div class="flex items-center gap-2 print:hidden">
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
                <Link href={address({ ...view, page: result.page - 1 })} class="inline-flex min-h-6 items-center underline underline-offset-4 print:hidden" data-test="previous-page">
                    {t('search.page.previous')}
                </Link>
            {/if}
            <span data-test="page-of">{t('search.page.of', { page: result.page, pages: result.pages })}</span>
            {#if result.page < result.pages}
                <Link href={address({ ...view, page: result.page + 1 })} class="inline-flex min-h-6 items-center underline underline-offset-4 print:hidden" data-test="next-page">
                    {t('search.page.next')}
                </Link>
            {/if}
            {#if result.pages > 1}
                <form class="flex items-center gap-2 print:hidden" onsubmit={go} data-test="go-to-page">
                    <label for="page-target">{t('lists.result.go_to')}</label>
                    <Input id="page-target" type="number" min={1} max={result.pages} bind:value={target} required class="w-20" data-test="page-target" />
                    <Button type="submit" variant="outline" size="sm">{t('lists.result.go')}</Button>
                </form>
            {/if}
        </nav>
    </div>
{/if}
