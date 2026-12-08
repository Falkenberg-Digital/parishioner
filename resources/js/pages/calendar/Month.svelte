<script module lang="ts">
    import { index } from '@/routes/calendar';

    export const layout = {
        breadcrumbs: [{ title: 'calendar.title', href: index() }],
    };
</script>

<script lang="ts">
    // The month view of the calendar (ADR-0085 item 19, FR-CAL-024 to FR-CAL-035): the shared
    // controls, the navigation by month and year, what the view could not show as it was asked,
    // the legend and the grid, with one row per list or, by resource, one row per room and piece of
    // equipment for the bookings of the first row's list. The address holds the whole state.
    import { router } from '@inertiajs/svelte';
    import CalendarBar from '@/components/calendar/CalendarBar.svelte';
    import DayLegend from '@/components/calendar/DayLegend.svelte';
    import CalendarToolbar from '@/components/calendar/CalendarToolbar.svelte';
    import MonthGrid from '@/components/calendar/MonthGrid.svelte';
    import type { MonthRow } from '@/components/calendar/MonthGrid.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { Label } from '@/components/ui/label';
    import { Switch } from '@/components/ui/switch';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { calendarAddress, printScope, withChanges, withRowAdded, withRowHidden, withRowList, withRowRemoved } from '@/lib/calendar';
    import type { CalendarBooking, CalendarQuery } from '@/lib/calendar';
    import { formatDate, formatDayRange, formatting, monthName } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import type { Colour } from '@/lib/results';

    type Steps = Record<'previousYear' | 'previous' | 'next' | 'nextYear', string>;
    type ShownList = { value: string; name: string | null; reason: string; available: boolean; shown: boolean };
    type Result = {
        total: number;
        complete: string | null;
        colour: { attribute: string; label: string; legend: Colour[] } | null;
        uncoloured: boolean;
        colours: { name: string; label: string }[];
        storedColour: string;
        bookings: CalendarBooking[];
    };
    type Row = { number: number; hidden: boolean; list: ShownList; result: Result | null };

    let {
        view,
        views,
        state: query,
        date,
        moved,
        today,
        days,
        month,
        steps,
        list,
        lists,
        parishes,
        toggles,
        dayKinds,
        dayColours,
        entries,
        rows,
        maxRows,
        resources,
    }: {
        view: string;
        views: string[];
        state: CalendarQuery;
        date: string;
        moved: boolean;
        today: string;
        days: string[];
        month: { year: number; month: number };
        steps: Steps;
        list: ShownList;
        lists: { value: string; name: string; mark: string | null }[];
        parishes: { value: number; label: string }[];
        toggles: { parish: number | null; colour: string; cancelled: boolean; days: string[]; titles: boolean; by: string };
        dayKinds: string[];
        dayColours: Record<string, number>;
        entries: Record<string, { kind: string; label: string; token: number }[]>;
        rows: Row[];
        maxRows: number;
        resources: { key: string; kind: string; name: string; group: string | null; active: boolean }[];
    } = $props();

    const format = formatting();
    function at(changed: CalendarQuery): string {
        return calendarAddress(view, changed);
    }

    function visit(changed: CalendarQuery) {
        router.visit(at(changed), { preserveScroll: true });
    }

    function dateOf(day: string): string {
        return formatDate(Date.parse(`${day}T12:00:00Z`) / 1000, format);
    }

    function moveTo(day: string | null): string {
        return at(withChanges(query, { date: day }));
    }

    function marked(offered: { name: string; mark: string | null }): string {
        return offered.mark === null ? offered.name : t(`calendar.list.${offered.mark}`, { name: offered.name });
    }

    function nameOf(row: Row): string {
        return row.list.name ?? t('calendar.list.unknown');
    }

    const first = $derived(rows[0]);
    const fallback = $derived(list.reason === 'fallback' && list.available);
    const byResource = $derived(toggles.by === 'resource');
    const colourOf = $derived(first.result);
    const shownRows = $derived(rows.filter((row) => !row.hidden));
    const hiddenRows = $derived(rows.filter((row) => row.hidden));

    /** By resource: one row per resource with bookings or still in use, then the bookings without a resource (default of OQ-055). */
    const resourceRows = $derived.by((): MonthRow[] => {
        const bookings = first.result?.bookings ?? [];
        const rowsOf = resources
            .map((resource) => ({ resource, bookings: bookings.filter((booking) => booking.resources.includes(resource.key)) }))
            .filter(({ resource, bookings: held }) => resource.active || held.length > 0)
            .map(({ resource, bookings: held }) => ({
                key: resource.key,
                heading: resource.active ? resource.name : t('calendar.resource.inactive', { name: resource.name }),
                detail: resource.group ?? undefined,
                bookings: held,
            }));

        return [...rowsOf, { key: 'none', heading: t('calendar.resource.none'), bookings: bookings.filter((booking) => booking.resources.length === 0) }];
    });

    const listRows = $derived(
        shownRows.map((row): MonthRow => ({ key: String(row.number), heading: t('calendar.month.row', { number: row.number }), bookings: row.result?.bookings ?? [] })),
    );

    const field = 'h-8 rounded-md border border-input bg-background px-2 text-sm';
</script>

{#snippet rowHead(shown: MonthRow)}
    {@const row = rows.find((held) => String(held.number) === shown.key) ?? first}
    <div class="grid gap-1">
        <Label for={`month-list-${row.number}`} class="sr-only">{t('calendar.month.row_list', { number: row.number })}</Label>
        <select
            id={`month-list-${row.number}`}
            class={`${field} w-full`}
            value={row.list.value}
            onchange={(event) => visit(withRowList(query, row.number, event.currentTarget.value))}
            data-test={`month-list-${row.number}`}
        >
            {#each lists as offered (offered.value)}
                <option value={offered.value}>{marked(offered)}</option>
            {/each}
            {#if !lists.some((offered) => offered.value === row.list.value)}
                <option value={row.list.value}>{t('calendar.list.unknown')}</option>
            {/if}
        </select>
    </div>
    {#if !row.list.available}
        <p class="text-xs text-destructive">{t('calendar.month.row_unavailable')}</p>
    {:else if !row.list.shown}
        <p class="text-xs text-destructive">{t('calendar.month.row_invalid')}</p>
    {:else if row.result !== null && row.result.complete !== null}
        <p class="text-xs">{t('calendar.bound', { count: row.result.bookings.length, day: dateOf(row.result.complete) })}</p>
    {/if}
    <div class="flex flex-wrap gap-1 print:hidden">
        <Button type="button" variant="outline" size="sm" onclick={() => visit(withRowHidden(query, row.number, true))} data-test={`month-hide-${row.number}`}>
            {t('calendar.month.hide')}
        </Button>
        {#if row.number > 1}
            <Button type="button" variant="outline" size="sm" onclick={() => visit(withRowRemoved(query, row.number))} data-test={`month-remove-${row.number}`}>
                {t('calendar.month.remove')}
            </Button>
        {/if}
    </div>
{/snippet}

<AppHead title={t('calendar.title')} />

<div class="flex flex-col gap-3 p-4">
    <CalendarBar
        scope={printScope(t, list.name, parishes, toggles.parish)}
        title={monthName(month.year, month.month, format)}
        navigation={t('calendar.month.navigation')}
        period={formatDayRange(days[0], days[days.length - 1], format)}
        previous={{ href: moveTo(steps.previous), label: t('calendar.month.step.previous') }}
        present={{ href: moveTo(null), label: t('calendar.today') }}
        next={{ href: moveTo(steps.next), label: t('calendar.month.step.next') }}
        jumps={[
            { key: 'previousYear', label: t('calendar.month.step.previous_year'), href: moveTo(steps.previousYear) },
            { key: 'nextYear', label: t('calendar.month.step.next_year'), href: moveTo(steps.nextYear) },
        ]}
        {date}
        address={(day) => moveTo(day)}
    >
        {#snippet aside()}
            {#if colourOf !== null && colourOf.colour !== null && colourOf.colour.legend.length > 0}
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1" data-test="calendar-legend">
                    <span id="calendar-legend-title" class="sr-only">{t('lists.colour.legend', { attribute: colourOf.colour.label })}</span>
                    <ul class="flex flex-wrap gap-x-3 gap-y-1" aria-labelledby="calendar-legend-title">
                        {#each colourOf.colour.legend as entry (entry.token + entry.label)}
                            <li><ValueMarker label={entry.label} token={entry.token} /></li>
                        {/each}
                    </ul>
                </div>
            {/if}
            <DayLegend kinds={toggles.days} colours={dayColours} />
        {/snippet}
    </CalendarBar>

    <CalendarToolbar
        {view}
        {views}
        {query}
        address={calendarAddress}
        {lists}
        list={list.value}
        listed={byResource}
        {parishes}
        parish={toggles.parish}
        colours={colourOf?.colours ?? []}
        colour={toggles.colour}
        cancelled={toggles.cancelled}
        {dayKinds}
        days={toggles.days}
    >
        {#snippet options()}
            <label class="grid gap-1">
                {t('calendar.by')}
                <select class={field} value={toggles.by} onchange={(event) => visit(withChanges(query, { by: event.currentTarget.value }))} data-test="calendar-by">
                    <option value="list">{t('calendar.by.list')}</option>
                    <option value="resource">{t('calendar.by.resource')}</option>
                </select>
            </label>
            <label class="flex items-center justify-between gap-3">
                {t('calendar.toggle.titles')}
                <Switch checked={toggles.titles} onclick={() => visit(withChanges(query, { titles: toggles.titles ? '0' : '1' }))} data-test="toggle-titles" />
            </label>
        {/snippet}
    </CalendarToolbar>

    {#if moved || !list.available || fallback || byResource || (colourOf !== null && colourOf.uncoloured)}
        <div class="space-y-1 text-sm" role="status" data-test="calendar-statements">
            {#if moved}
                <p data-test="calendar-moved">{t('calendar.month.moved', { date: dateOf(date) })}</p>
            {/if}
            {#if !list.available}
                <p class="text-destructive" data-test="calendar-list-unavailable">{t('calendar.list.unavailable')}</p>
            {:else if fallback}
                <p data-test="calendar-list-shown">{t('calendar.list.reason.fallback', { name: list.name ?? '' })}</p>
            {/if}
            {#if byResource}
                <p data-test="calendar-by-resource">{t('calendar.month.by_resource', { name: nameOf(first) })}</p>
                {#if first.result !== null && first.result.complete !== null}
                    <p data-test="calendar-bound">{t('calendar.bound', { count: first.result.bookings.length, day: dateOf(first.result.complete) })}</p>
                {/if}
            {/if}
            {#if colourOf !== null && colourOf.uncoloured}
                <p class="text-muted-foreground" data-test="calendar-uncoloured">{t('lists.colour.unavailable')}</p>
            {/if}
        </div>
    {/if}

    <section aria-labelledby="calendar-month">
        <h2 id="calendar-month" class="sr-only">{t('calendar.month.rows')}</h2>
        {#if byResource}
            <MonthGrid {days} {today} rows={resourceRows} titles={toggles.titles} {entries} />
        {:else if listRows.length > 0}
            <MonthGrid {days} {today} rows={listRows} titles={toggles.titles} {entries} head={rowHead} />
        {:else}
            <p class="rounded-lg border border-border p-4 text-sm" data-test="month-none-shown">{t('calendar.month.none_shown')}</p>
        {/if}
    </section>

    {#if !byResource}
        <div class="flex flex-wrap items-start gap-6 print:hidden">
            {#if rows.length < maxRows}
                <Button type="button" variant="outline" onclick={() => visit(withRowAdded(query, lists[0]?.value ?? 'all'))} data-test="month-add-row">
                    {t('calendar.month.add')}
                </Button>
            {:else}
                <p class="text-sm text-muted-foreground" data-test="month-full">{t('calendar.month.full', { count: maxRows })}</p>
            {/if}
            {#if hiddenRows.length > 0}
                <section aria-labelledby="month-hidden" class="space-y-1 text-sm" data-test="month-hidden">
                    <h3 id="month-hidden" class="font-medium">{t('calendar.month.hidden')}</h3>
                    <ul class="space-y-1">
                        {#each hiddenRows as row (row.number)}
                            <li class="flex items-center gap-2">
                                {t('calendar.month.hidden_row', { number: row.number, name: nameOf(row) })}
                                <Button type="button" variant="outline" size="sm" onclick={() => visit(withRowHidden(query, row.number, false))} data-test={`month-show-${row.number}`}>
                                    {t('calendar.month.show')}
                                </Button>
                            </li>
                        {/each}
                    </ul>
                </section>
            {/if}
        </div>
    {/if}
</div>
