<script module lang="ts">
    import { index } from '@/routes/calendar';

    export const layout = {
        breadcrumbs: [{ title: 'calendar.title', href: index() }],
    };
</script>

<script lang="ts">
    // The day-by-resource view of the calendar (ADR-0085 item 20, FR-CAL-049 to FR-CAL-056): the
    // shared controls, the group, the navigation by day, week, month and year, what the view could
    // not show as it was asked, the legend and the grid. The address holds the whole state.
    import { router } from '@inertiajs/svelte';
    import CalendarBar from '@/components/calendar/CalendarBar.svelte';
    import DayLegend from '@/components/calendar/DayLegend.svelte';
    import CalendarToolbar from '@/components/calendar/CalendarToolbar.svelte';
    import DayGrid from '@/components/calendar/DayGrid.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { calendarAddress, printScope, withChanges } from '@/lib/calendar';
    import type { CalendarBooking, CalendarQuery } from '@/lib/calendar';
    import { formatDate, formatting, weekDayName } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import type { Colour } from '@/lib/results';

    type Steps = Record<'previousYear' | 'previousMonth' | 'previousWeek' | 'previous' | 'next' | 'nextWeek' | 'nextMonth' | 'nextYear', string>;

    let {
        view,
        views,
        state: query,
        date,
        moved,
        today,
        steps,
        list,
        lists,
        parishes,
        toggles,
        dayKinds,
        dayColours,
        entries,
        groups,
        group,
        columns,
        result,
        conflicts,
        unavailable,
        mayCreate,
        clock,
    }: {
        view: string;
        views: string[];
        state: CalendarQuery;
        date: string;
        moved: boolean;
        today: string;
        steps: Steps;
        list: { value: string; name: string | null; reason: string; available: boolean; shown: boolean };
        lists: { value: string; name: string; mark: string | null }[];
        parishes: { value: number; label: string }[];
        toggles: { parish: number | null; colour: string; cancelled: boolean; days: string[] };
        dayKinds: string[];
        dayColours: Record<string, number>;
        entries: Record<string, { kind: string; label: string; token: number }[]>;
        groups: { value: string; name: string }[];
        group: { value: string; available: boolean };
        columns: { key: string; kind: string; id: number; name: string; active: boolean }[];
        result: {
            total: number;
            complete: string | null;
            colour: { attribute: string; label: string; legend: Colour[] } | null;
            uncoloured: boolean;
            colours: { name: string; label: string }[];
            storedColour: string;
            bookings: CalendarBooking[];
        } | null;
        conflicts: Record<number, string[]>;
        unavailable: Record<string, { booking: number; type: string; from: number; to: number }[]>;
        mayCreate: boolean;
        clock: Record<string, { skipped?: [number, number]; repeated?: [number, number] }>;
    } = $props();

    const format = formatting();
    function at(changed: CalendarQuery): string {
        return calendarAddress(view, changed);
    }

    function moveTo(day: string | null): string {
        return at(withChanges(query, { date: day }));
    }

    function weekDay(day: string): number {
        const number = new Date(`${day}T12:00:00Z`).getUTCDay();

        return number === 0 ? 7 : number;
    }

    const groupName = $derived(groups.find((offered) => offered.value === group.value)?.name ?? '');
    const bookings = $derived(result?.bookings ?? []);
    // A column for every resource still in use, and for one that is not while it has bookings.
    const shown = $derived(columns.filter((column) => column.active || bookings.some((booking) => booking.resources.includes(column.key))));
    const dateText = $derived(formatDate(Date.parse(`${date}T12:00:00Z`) / 1000, format));

    const jumps: [keyof Steps, string][] = [
        ['previousYear', 'calendar.step.previous_year'],
        ['previousMonth', 'calendar.day.step.previous_month'],
        ['previousWeek', 'calendar.day.step.previous_week'],
        ['nextWeek', 'calendar.day.step.next_week'],
        ['nextMonth', 'calendar.day.step.next_month'],
        ['nextYear', 'calendar.step.next_year'],
    ];
    const notices = $derived(
        moved ||
            !group.available ||
            !list.available ||
            !list.shown ||
            list.reason === 'fallback' ||
            (entries[date] ?? []).length > 0 ||
            clock[date] !== undefined ||
            (result !== null && (result.complete !== null || result.uncoloured)) ||
            !mayCreate,
    );
    const field = 'h-8 rounded-md border border-input bg-background px-2 text-sm';
</script>

<AppHead title={t('calendar.title')} />

<div class="flex flex-col gap-3 p-4">
    <CalendarBar
        scope={printScope(t, list.name, parishes, toggles.parish)}
        title={t('calendar.day.title', { weekday: weekDayName(weekDay(date), format), date: dateText })}
        navigation={t('calendar.day.navigation')}
        period={date === today ? t('calendar.day.group_today', { group: groupName }) : t('calendar.day.group', { group: groupName })}
        previous={{ href: moveTo(steps.previous), label: t('calendar.day.step.previous') }}
        present={{ href: moveTo(null), label: t('calendar.today') }}
        next={{ href: moveTo(steps.next), label: t('calendar.day.step.next') }}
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
        {#snippet actions()}
            <select
                aria-label={t('calendar.group')}
                class={field}
                value={group.value}
                onchange={(event) => router.visit(at(withChanges(query, { group: event.currentTarget.value })), { preserveScroll: true })}
                data-test="calendar-group"
            >
                {#each groups as offered (offered.value)}
                    <option value={offered.value}>{offered.name}</option>
                {/each}
            </select>
        {/snippet}
    </CalendarToolbar>

    {#if notices}
        <div class="space-y-1 text-sm" role="status" data-test="calendar-statements">
            {#if moved}
                <p data-test="calendar-moved">{t('calendar.day.moved', { date: dateText })}</p>
            {/if}
            {#if !group.available}
                <p class="text-destructive" data-test="calendar-group-unavailable">{t('calendar.group.unavailable', { group: groupName })}</p>
            {/if}
            {#if !list.available}
                <p class="text-destructive" data-test="calendar-list-unavailable">{t('calendar.list.unavailable')}</p>
            {:else if !list.shown}
                <p class="text-destructive" data-test="calendar-list-invalid">{t('calendar.list.invalid')}</p>
            {:else if list.reason === 'fallback'}
                <p data-test="calendar-list-shown">{t('calendar.list.reason.fallback', { name: list.name ?? '' })}</p>
            {/if}
            {#each entries[date] ?? [] as entry (entry.kind + entry.label)}
                <p><ValueMarker class="text-sm" label={t('calendar.entry', { kind: t(`calendar.day.${entry.kind}`), label: entry.label })} token={entry.token} /></p>
            {/each}
            {#if clock[date]?.skipped}
                <p>{t('calendar.clock.forward')}</p>
            {/if}
            {#if clock[date]?.repeated}
                <p>{t('calendar.clock.back')}</p>
            {/if}
            {#if result !== null && result.complete !== null}
                <p data-test="calendar-bound">{t('calendar.bound', { count: result.bookings.length, day: dateText })}</p>
            {/if}
            {#if result !== null && result.uncoloured}
                <p class="text-muted-foreground" data-test="calendar-uncoloured">{t('lists.colour.unavailable')}</p>
            {/if}
            {#if !mayCreate}
                <p class="text-muted-foreground" data-test="calendar-may-not-create">{t('calendar.free.permission')}</p>
            {/if}
        </div>
    {/if}

    <section aria-labelledby="calendar-day">
        <h2 id="calendar-day" class="sr-only">{t('calendar.day.columns')}</h2>
        {#if shown.length > 0}
            <DayGrid day={date} columns={shown} {bookings} {conflicts} {unavailable} {mayCreate} {clock} />
        {:else}
            <p class="rounded-lg border border-border p-4 text-sm" data-test="day-empty">
                {group.value === 'equipment' ? t('calendar.day.no_equipment') : t('calendar.day.no_rooms')}
            </p>
        {/if}
    </section>
</div>
