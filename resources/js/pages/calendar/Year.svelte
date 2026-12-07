<script module lang="ts">
    import { index } from '@/routes/calendar';

    export const layout = {
        breadcrumbs: [{ title: 'calendar.title', href: index() }],
    };
</script>

<script lang="ts">
    // The year view of the calendar (ADR-0085 item 21, FR-CAL-012 to FR-CAL-023): the shared
    // controls, the mode, the threshold and the labels, the navigation by year, what the view could
    // not show as it was asked, the legend, the grid of twelve months, the summary of the selected
    // day and the absence layer. The address holds the whole state.
    import { router } from '@inertiajs/svelte';
    import AbsenceLayer from '@/components/calendar/AbsenceLayer.svelte';
    import CalendarControls from '@/components/calendar/CalendarControls.svelte';
    import YearGrid from '@/components/calendar/YearGrid.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { bookingState } from '@/lib/bookings';
    import { absenceDays, calendarAddress, tallyYear, withChanges } from '@/lib/calendar';
    import type { CalendarBooking, CalendarQuery } from '@/lib/calendar';
    import { formatDate, formatDateTime, formatting } from '@/lib/format';
    import { t, tc } from '@/lib/i18n';
    import type { Colour } from '@/lib/results';
    import { show } from '@/routes/bookings';

    type Steps = Record<'previous' | 'next', string>;
    type Result = {
        total: number;
        complete: string | null;
        colour: { attribute: string; label: string; legend: Colour[] } | null;
        uncoloured: boolean;
        colours: { name: string; label: string }[];
        storedColour: string;
        bookings: CalendarBooking[];
    };
    type Entry = { absence: number; person: number; name: string; type: string; first: string; last: string };

    let {
        view,
        views,
        state: query,
        date,
        moved,
        today,
        days,
        year,
        steps,
        list,
        lists,
        parishes,
        toggles,
        dayKinds,
        entries,
        result,
        absences,
    }: {
        view: string;
        views: string[];
        state: CalendarQuery;
        date: string;
        moved: boolean;
        today: string;
        days: string[];
        year: number;
        steps: Steps;
        list: { value: string; name: string | null; reason: string; available: boolean; shown: boolean };
        lists: { value: string; name: string; mark: string | null }[];
        parishes: { value: number; label: string }[];
        toggles: { parish: number | null; colour: string; cancelled: boolean; days: string[]; mode: string; threshold: number; labels: boolean };
        dayKinds: string[];
        entries: Record<string, { kind: string; label: string }[]>;
        result: Result | null;
        absences: { offered: { id: number; name: string }[]; shown: number[]; rows: { group: number; entries: Entry[] }[] };
    } = $props();

    const format = formatting();
    let target = $state('');
    let threshold = $state('');

    $effect.pre(() => {
        target = date;
        threshold = String(toggles.threshold);
    });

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

    function go(event: SubmitEvent) {
        event.preventDefault();
        if (/^\d{4}-\d{2}-\d{2}$/.test(target)) {
            router.visit(moveTo(target));
        }
    }

    function setThreshold(event: SubmitEvent) {
        event.preventDefault();
        if (/^[1-9]\d{0,2}$/.test(threshold)) {
            visit(withChanges(query, { threshold }));
        }
    }

    function times(booking: CalendarBooking): string {
        return t('calendar.time.range', { start: formatDateTime(booking.start.at, format), end: formatDateTime(booking.end.at, format) });
    }

    const heat = $derived(toggles.mode === 'heat');
    const tally = $derived(tallyYear(result?.bookings ?? [], days));
    const marks = $derived(absenceDays(absences.rows, days));
    const absenceTypes = $derived([...new Set(Object.values(marks).flat())]);
    const chosen = $derived(tally[date]?.bookings ?? []);
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const step = 'rounded-md border border-input px-2.5 py-1.5 text-sm hover:bg-accent';
</script>

<AppHead title={t('calendar.title')} />

<div class="space-y-4 p-4">
    <Heading level={1} title={String(year)} description={t('calendar.week.period', { first: dateOf(days[0]), last: dateOf(days[days.length - 1]) })} />

    <CalendarControls
        {view}
        {views}
        {query}
        address={calendarAddress}
        {lists}
        list={list.value}
        {parishes}
        parish={toggles.parish}
        colours={result?.colours ?? []}
        colour={toggles.colour}
        cancelled={toggles.cancelled}
        {dayKinds}
        days={toggles.days}
    />

    <div class="flex flex-wrap items-end gap-3 print:hidden">
        <nav aria-label={t('calendar.year.navigation')} class="flex flex-wrap gap-1" data-test="year-navigation">
            <a href={moveTo(steps.previous)} class={step} data-test="step-previous">{t('calendar.year.step.previous')}</a>
            <a href={moveTo(null)} class={step} data-test="step-today">{t('calendar.year.step.today')}</a>
            <a href={moveTo(steps.next)} class={step} data-test="step-next">{t('calendar.year.step.next')}</a>
        </nav>
        <form class="flex items-end gap-2" onsubmit={go} data-test="calendar-go">
            <div class="grid gap-1">
                <Label for="calendar-date">{t('calendar.date')}</Label>
                <Input id="calendar-date" type="date" min="2000-01-01" max="2099-12-31" bind:value={target} class="w-40" data-test="calendar-date" />
            </div>
            <Button type="submit" variant="outline">{t('calendar.go')}</Button>
        </form>
        <div class="grid gap-1">
            <Label for="calendar-mode">{t('calendar.year.mode')}</Label>
            <select id="calendar-mode" class={field} value={toggles.mode} onchange={(event) => visit(withChanges(query, { mode: event.currentTarget.value }))} data-test="calendar-mode">
                <option value="calendar">{t('calendar.year.mode.calendar')}</option>
                <option value="heat">{t('calendar.year.mode.heat')}</option>
            </select>
        </div>
        {#if heat}
            <form class="flex items-end gap-2" onsubmit={setThreshold} data-test="calendar-threshold">
                <div class="grid gap-1">
                    <Label for="calendar-threshold-value">{t('calendar.year.threshold')}</Label>
                    <Input id="calendar-threshold-value" type="number" min="1" max="999" bind:value={threshold} class="w-24" data-test="calendar-threshold-value" />
                </div>
                <Button type="submit" variant="outline">{t('calendar.year.threshold.apply')}</Button>
            </form>
        {/if}
        <label class="flex h-9 items-center gap-2 text-sm">
            {t('calendar.toggle.labels')}
            <Switch checked={toggles.labels} onclick={() => visit(withChanges(query, { labels: toggles.labels ? '0' : '1' }))} data-test="toggle-labels" />
        </label>
        <Button type="button" variant="outline" onclick={() => window.print()} data-test="calendar-print">{t('calendar.print')}</Button>
    </div>

    <div class="space-y-1 text-sm" role="status" data-test="calendar-statements">
        {#if moved}
            <p data-test="calendar-moved">{t('calendar.year.moved', { date: dateOf(date) })}</p>
        {/if}
        {#if !list.available}
            <p class="text-destructive" data-test="calendar-list-unavailable">{t('calendar.list.unavailable')}</p>
        {:else}
            <p data-test="calendar-list-shown">{t(`calendar.list.reason.${list.reason}`, { name: list.name ?? '' })}</p>
            {#if !list.shown}
                <p class="text-destructive" data-test="calendar-list-invalid">{t('calendar.list.invalid')}</p>
            {/if}
        {/if}
        {#if result !== null && result.complete !== null}
            <p data-test="calendar-bound">{t('calendar.bound', { count: result.bookings.length, day: dateOf(result.complete) })}</p>
        {/if}
        {#if result !== null && result.uncoloured}
            <p class="text-muted-foreground" data-test="calendar-uncoloured">{t('lists.colour.unavailable')}</p>
        {/if}
        <p class="text-muted-foreground print:hidden">{t('calendar.export.later')}</p>
    </div>

    <section aria-labelledby="calendar-legend-heading" class="space-y-1 text-sm" data-test="calendar-legend">
        <h2 id="calendar-legend-heading" class="font-medium">{t('calendar.year.legend')}</h2>
        <ul class="flex flex-wrap gap-x-4 gap-y-1">
            {#if heat}
                <li class="flex items-center gap-1.5" data-test="legend-heat">
                    <span aria-hidden="true" class="size-4 rounded-sm border border-border bg-background"></span>{t('calendar.year.heat.empty')}
                </li>
                <li class="flex items-center gap-1.5">
                    <span aria-hidden="true" class="size-4 rounded-sm border border-border bg-primary/10"></span>{t('calendar.year.heat.normal', { threshold: toggles.threshold })}
                </li>
                <li class="flex items-center gap-1.5">
                    <span aria-hidden="true" class="size-4 rounded-sm border-2 border-foreground bg-primary/30"></span>{t('calendar.year.heat.high', { threshold: toggles.threshold })}
                </li>
            {:else}
                <li class="flex items-center gap-1.5" data-test="legend-count">{t('calendar.year.legend.count')}</li>
                <li class="flex items-center gap-1.5">
                    <span aria-hidden="true" class="size-4 rounded-sm border border-dashed border-border bg-muted"></span>{t('calendar.year.legend.weekend')}
                </li>
            {/if}
            {#each toggles.days as kind (kind)}
                <li data-test="legend-day">{t('calendar.year.legend.day', { kind: t(`calendar.day.${kind}`) })}</li>
            {/each}
            {#each absenceTypes as type (type)}
                <li data-test="legend-absence">{t('calendar.year.absent', { types: type })}</li>
            {/each}
            {#if result !== null && result.colour !== null}
                {#each result.colour.legend as entry (entry.token + entry.label)}
                    <li><ValueMarker label={entry.label} token={entry.token} /></li>
                {/each}
            {/if}
        </ul>
        {#if heat}
            <p class="text-muted-foreground">{t('calendar.year.heat.counts', { threshold: toggles.threshold })}</p>
        {/if}
    </section>

    <section aria-labelledby="calendar-year" class="space-y-2">
        <h2 id="calendar-year" class="sr-only">{t('calendar.year.months')}</h2>
        <YearGrid
            {year}
            {today}
            selected={date}
            {tally}
            {heat}
            threshold={toggles.threshold}
            labels={toggles.labels}
            complete={result?.complete ?? null}
            {entries}
            absences={marks}
            address={(day) => at(withChanges(query, { date: day }))}
        />
    </section>

    <section aria-labelledby="year-summary" class="space-y-2" data-test="year-summary">
        <h2 id="year-summary" class="text-base font-medium">{t('calendar.year.summary', { date: dateOf(date) })}</h2>
        <p class="text-sm text-muted-foreground" data-test="year-summary-count">{tc('calendar.month.count', chosen.length)}</p>
        {#if chosen.length > 0}
            <ul class="space-y-1 text-sm">
                {#each chosen as booking (booking.id)}
                    {@const state = bookingState({ status: booking.status, rentalStatus: null }, t)}
                    <li>
                        <a href={show(booking.id).url} class="inline-flex min-h-6 flex-wrap items-center gap-x-2 underline" data-test="year-summary-booking">
                            <span class={booking.cancelled ? 'line-through' : undefined}>{booking.title}</span>
                            <span>{times(booking)}</span>
                            {#if booking.rooms.length > 0}
                                <span>{booking.rooms.join(', ')}</span>
                            {/if}
                            {#if state !== null}
                                <StatusBadge label={state.text} tone={state.tone} />
                            {/if}
                        </a>
                    </li>
                {/each}
            </ul>
        {/if}
    </section>

    <AbsenceLayer {absences} first={days[0]} last={days[days.length - 1]} {query} address={(changed) => at(changed)} />
</div>
