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
    import CalendarControls from '@/components/calendar/CalendarControls.svelte';
    import DayGrid from '@/components/calendar/DayGrid.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { calendarAddress, withChanges } from '@/lib/calendar';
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
        entries: Record<string, { kind: string; label: string }[]>;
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
    let target = $state('');

    $effect.pre(() => {
        target = date;
    });

    function at(changed: CalendarQuery): string {
        return calendarAddress(view, changed);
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

    function weekDay(day: string): number {
        const number = new Date(`${day}T12:00:00Z`).getUTCDay();

        return number === 0 ? 7 : number;
    }

    const groupName = $derived(groups.find((offered) => offered.value === group.value)?.name ?? '');
    const bookings = $derived(result?.bookings ?? []);
    // A column for every resource still in use, and for one that is not while it has bookings.
    const shown = $derived(columns.filter((column) => column.active || bookings.some((booking) => booking.resources.includes(column.key))));
    const dateText = $derived(formatDate(Date.parse(`${date}T12:00:00Z`) / 1000, format));

    const navigation: [keyof Steps, string][] = [
        ['previousYear', 'calendar.step.previous_year'],
        ['previousMonth', 'calendar.day.step.previous_month'],
        ['previousWeek', 'calendar.day.step.previous_week'],
        ['previous', 'calendar.day.step.previous'],
    ];
    const forward: [keyof Steps, string][] = [
        ['next', 'calendar.day.step.next'],
        ['nextWeek', 'calendar.day.step.next_week'],
        ['nextMonth', 'calendar.day.step.next_month'],
        ['nextYear', 'calendar.step.next_year'],
    ];
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead title={t('calendar.title')} />

<div class="space-y-4 p-4">
    <Heading
        level={1}
        title={t('calendar.day.title', { weekday: weekDayName(weekDay(date), format), date: dateText })}
        description={date === today ? t('calendar.day.group_today', { group: groupName }) : t('calendar.day.group', { group: groupName })}
    />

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
        <div class="grid gap-1">
            <Label for="calendar-group">{t('calendar.group')}</Label>
            <select
                id="calendar-group"
                class={field}
                value={group.value}
                onchange={(event) => router.visit(at(withChanges(query, { group: event.currentTarget.value })), { preserveScroll: true })}
                data-test="calendar-group"
            >
                {#each groups as offered (offered.value)}
                    <option value={offered.value}>{offered.name}</option>
                {/each}
            </select>
        </div>
        <nav aria-label={t('calendar.day.navigation')} class="flex flex-wrap gap-1" data-test="day-navigation">
            {#each navigation as [step, key] (step)}
                <a href={moveTo(steps[step])} class="rounded-md border border-input px-2.5 py-1.5 text-sm hover:bg-accent" data-test={`step-${step}`}>{t(key)}</a>
            {/each}
            <a href={moveTo(null)} class="rounded-md border border-input px-2.5 py-1.5 text-sm hover:bg-accent" data-test="step-today">{t('calendar.today')}</a>
            {#each forward as [step, key] (step)}
                <a href={moveTo(steps[step])} class="rounded-md border border-input px-2.5 py-1.5 text-sm hover:bg-accent" data-test={`step-${step}`}>{t(key)}</a>
            {/each}
        </nav>
        <form class="flex items-end gap-2" onsubmit={go} data-test="calendar-go">
            <div class="grid gap-1">
                <Label for="calendar-date">{t('calendar.date')}</Label>
                <Input id="calendar-date" type="date" min="2000-01-01" max="2099-12-31" bind:value={target} class="w-40" data-test="calendar-date" />
            </div>
            <Button type="submit" variant="outline">{t('calendar.go')}</Button>
        </form>
        <Button type="button" variant="outline" onclick={() => window.print()} data-test="calendar-print">{t('calendar.print')}</Button>
    </div>

    <div class="space-y-1 text-sm" role="status" data-test="calendar-statements">
        {#if moved}
            <p data-test="calendar-moved">{t('calendar.day.moved', { date: dateText })}</p>
        {/if}
        {#if !group.available}
            <p class="text-destructive" data-test="calendar-group-unavailable">{t('calendar.group.unavailable', { group: groupName })}</p>
        {/if}
        {#if !list.available}
            <p class="text-destructive" data-test="calendar-list-unavailable">{t('calendar.list.unavailable')}</p>
        {:else}
            <p data-test="calendar-list-shown">{t(`calendar.list.reason.${list.reason}`, { name: list.name ?? '' })}</p>
            {#if !list.shown}
                <p class="text-destructive" data-test="calendar-list-invalid">{t('calendar.list.invalid')}</p>
            {/if}
        {/if}
        {#each entries[date] ?? [] as entry (entry.kind + entry.label)}
            <p>{t('calendar.entry', { kind: t(`calendar.day.${entry.kind}`), label: entry.label })}</p>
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
        <p class="text-muted-foreground print:hidden">{t('calendar.export.later')}</p>
    </div>

    {#if result !== null && result.colour !== null && result.colour.legend.length > 0}
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm" data-test="calendar-legend">
            <span id="calendar-legend-title" class="text-muted-foreground">{t('lists.colour.legend', { attribute: result.colour.label })}</span>
            <ul class="flex flex-wrap gap-x-4 gap-y-1" aria-labelledby="calendar-legend-title">
                {#each result.colour.legend as entry (entry.token + entry.label)}
                    <li><ValueMarker label={entry.label} token={entry.token} /></li>
                {/each}
            </ul>
        </div>
    {/if}

    <section aria-labelledby="calendar-day" class="space-y-2">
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
