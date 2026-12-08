<script module lang="ts">
    import { index } from '@/routes/calendar';

    export const layout = {
        breadcrumbs: [{ title: 'calendar.title', href: index() }],
    };
</script>

<script lang="ts">
    // The week view of the calendar (ADR-0085 items 1 to 18, FR-CAL-036 to FR-CAL-048): the
    // shared controls, the navigation by week, four weeks and year, what the view could not show
    // as it was asked, the legend, the grid and the absence layer. The address holds the whole state.
    import { router } from '@inertiajs/svelte';
    import AbsenceLayer from '@/components/calendar/AbsenceLayer.svelte';
    import CalendarBar from '@/components/calendar/CalendarBar.svelte';
    import DayLegend from '@/components/calendar/DayLegend.svelte';
    import CalendarToolbar from '@/components/calendar/CalendarToolbar.svelte';
    import WeekGrid from '@/components/calendar/WeekGrid.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Switch } from '@/components/ui/switch';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { calendarAddress, printScope, withChanges } from '@/lib/calendar';
    import type { CalendarBooking, CalendarQuery } from '@/lib/calendar';
    import { formatDate, formatDayRange, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import type { Colour } from '@/lib/results';

    type Steps = Record<'previousYear' | 'previousMonth' | 'previous' | 'next' | 'nextMonth' | 'nextYear', string>;

    let {
        view,
        views,
        state: query,
        date,
        moved,
        today,
        days,
        week,
        steps,
        list,
        lists,
        parishes,
        toggles,
        dayKinds,
        dayColours,
        result,
        entries,
        absences,
        clock,
    }: {
        view: string;
        views: string[];
        state: CalendarQuery;
        date: string;
        moved: boolean;
        today: string;
        days: string[];
        week: { year: number; week: number };
        steps: Steps;
        list: { value: string; name: string | null; reason: string; available: boolean; shown: boolean };
        lists: { value: string; name: string; mark: string | null }[];
        parishes: { value: number; label: string }[];
        toggles: { parish: number | null; colour: string; cancelled: boolean; days: string[]; split: boolean; own: boolean; approvals: boolean; dedupe: boolean };
        dayKinds: string[];
        dayColours: Record<string, number>;
        result: {
            total: number;
            complete: string | null;
            colour: { attribute: string; label: string; legend: Colour[] } | null;
            uncoloured: boolean;
            colours: { name: string; label: string }[];
            storedColour: string;
            bookings: CalendarBooking[];
        } | null;
        entries: Record<string, { kind: string; label: string; token: number }[]>;
        absences: {
            offered: { id: number; name: string }[];
            shown: number[];
            rows: { group: number; entries: { absence: number; person: number; name: string; type: string; first: string; last: string }[] }[];
        };
        clock: Record<string, { skipped?: [number, number]; repeated?: [number, number] }>;
    } = $props();

    const format = formatting();
    function at(query: CalendarQuery): string {
        return calendarAddress(view, query);
    }

    function dateOf(day: string): string {
        return formatDate(Date.parse(`${day}T12:00:00Z`) / 1000, format);
    }

    function moveTo(day: string | null): string {
        return at(withChanges(query, { date: day }));
    }

    function toggle(key: 'split' | 'own' | 'approvals' | 'dedupe') {
        router.visit(at(withChanges(query, { [key]: toggles[key] ? '0' : '1' })), { preserveScroll: true });
    }

    const heading = $derived(
        String(week.year) === date.slice(0, 4) ? t('calendar.week.title', { week: week.week }) : t('calendar.week.title_year', { week: week.week, year: week.year }),
    );
    const jumps: [keyof Steps, string][] = [
        ['previousYear', 'calendar.step.previous_year'],
        ['previousMonth', 'calendar.step.previous_month'],
        ['nextMonth', 'calendar.step.next_month'],
        ['nextYear', 'calendar.step.next_year'],
    ];
    const weekToggles = ['split', 'own', 'approvals'] as const;
</script>

<AppHead title={t('calendar.title')} />

<div class="flex flex-col gap-3 p-4">
    <CalendarBar
        scope={printScope(t, list.name, parishes, toggles.parish)}
        title={heading}
        navigation={t('calendar.navigation')}
        period={formatDayRange(days[0], days[6], format)}
        previous={{ href: moveTo(steps.previous), label: t('calendar.step.previous') }}
        present={{ href: moveTo(null), label: t('calendar.today') }}
        next={{ href: moveTo(steps.next), label: t('calendar.step.next') }}
        jumps={jumps.map(([key, label]) => ({ key, label: t(label), href: moveTo(steps[key]) }))}
        {date}
        address={(day) => moveTo(day)}
    >
        {#snippet aside()}
            {#if result !== null && result.colour !== null && result.colour.legend.length > 0}
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1" data-test="calendar-legend">
                    <span id="calendar-legend-title" class="sr-only">{t('lists.colour.legend', { attribute: result.colour.label })}</span>
                    <ul class="flex flex-wrap gap-x-3 gap-y-1" aria-labelledby="calendar-legend-title">
                        {#each result.colour.legend as entry (entry.token + entry.label)}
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
        {parishes}
        parish={toggles.parish}
        colours={result?.colours ?? []}
        colour={toggles.colour}
        cancelled={toggles.cancelled}
        {dayKinds}
        days={toggles.days}
    >
        {#snippet options()}
            {#each weekToggles as key (key)}
                <label class="flex items-center justify-between gap-3">
                    {t(`calendar.toggle.${key}`)}
                    <Switch checked={toggles[key]} onclick={() => toggle(key)} data-test={`toggle-${key}`} />
                </label>
            {/each}
            {#if absences.offered.length > 0}
                <label class="flex items-center justify-between gap-3">
                    {t('calendar.toggle.dedupe')}
                    <Switch checked={toggles.dedupe} onclick={() => toggle('dedupe')} data-test="toggle-dedupe" />
                </label>
            {/if}
        {/snippet}
    </CalendarToolbar>

    {#if moved || !list.available || !list.shown || list.reason === 'fallback' || (result !== null && (result.complete !== null || result.uncoloured))}
        <div class="space-y-1 text-sm" role="status" data-test="calendar-statements">
            {#if moved}
                <p data-test="calendar-moved">{t('calendar.moved', { date: dateOf(date) })}</p>
            {/if}
            {#if !list.available}
                <p class="text-destructive" data-test="calendar-list-unavailable">{t('calendar.list.unavailable')}</p>
            {:else if !list.shown}
                <p class="text-destructive" data-test="calendar-list-invalid">{t('calendar.list.invalid')}</p>
            {:else if list.reason === 'fallback'}
                <p data-test="calendar-list-shown">{t('calendar.list.reason.fallback', { name: list.name ?? '' })}</p>
            {/if}
            {#if result !== null && result.complete !== null}
                <p data-test="calendar-bound">{t('calendar.bound', { count: result.bookings.length, day: dateOf(result.complete) })}</p>
            {/if}
            {#if result !== null && result.uncoloured}
                <p class="text-muted-foreground" data-test="calendar-uncoloured">{t('lists.colour.unavailable')}</p>
            {/if}
        </div>
    {/if}

    <section aria-labelledby="calendar-week">
        <h2 id="calendar-week" class="sr-only">{t('calendar.week.days')}</h2>
        <WeekGrid
            {days}
            {today}
            bookings={result?.bookings ?? []}
            split={toggles.split}
            own={toggles.own}
            approvals={toggles.approvals}
            {entries}
            {clock}
        />
    </section>

    <AbsenceLayer {absences} first={days[0]} last={days[6]} {query} address={(query) => at(query)} />
</div>
