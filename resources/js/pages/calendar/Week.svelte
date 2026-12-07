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
    import CalendarControls from '@/components/calendar/CalendarControls.svelte';
    import WeekGrid from '@/components/calendar/WeekGrid.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Switch } from '@/components/ui/switch';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { withChanges } from '@/lib/calendar';
    import type { CalendarBooking, CalendarQuery } from '@/lib/calendar';
    import { formatDate, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import type { Colour } from '@/lib/results';
    import { week as weekRoute } from '@/routes/calendar';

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
        result: {
            total: number;
            complete: string | null;
            colour: { attribute: string; label: string; legend: Colour[] } | null;
            uncoloured: boolean;
            colours: { name: string; label: string }[];
            storedColour: string;
            bookings: CalendarBooking[];
        } | null;
        entries: Record<string, { kind: string; label: string }[]>;
        absences: {
            offered: { id: number; name: string }[];
            shown: number[];
            rows: { group: number; entries: { absence: number; person: number; name: string; type: string; first: string; last: string }[] }[];
        };
        clock: Record<string, { skipped?: [number, number]; repeated?: [number, number] }>;
    } = $props();

    const format = formatting();
    let target = $state('');

    $effect.pre(() => {
        target = date;
    });

    function address(_view: string, query: CalendarQuery): string {
        return weekRoute({ query }).url;
    }

    function at(query: CalendarQuery): string {
        return address(view, query);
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

    function toggle(key: 'split' | 'own' | 'approvals' | 'dedupe') {
        router.visit(at(withChanges(query, { [key]: toggles[key] ? '0' : '1' })), { preserveScroll: true });
    }

    const heading = $derived(
        String(week.year) === date.slice(0, 4) ? t('calendar.week.title', { week: week.week }) : t('calendar.week.title_year', { week: week.week, year: week.year }),
    );
    const navigation: [keyof Steps, string][] = [
        ['previousYear', 'calendar.step.previous_year'],
        ['previousMonth', 'calendar.step.previous_month'],
        ['previous', 'calendar.step.previous'],
    ];
    const forward: [keyof Steps, string][] = [
        ['next', 'calendar.step.next'],
        ['nextMonth', 'calendar.step.next_month'],
        ['nextYear', 'calendar.step.next_year'],
    ];
    const weekToggles = ['split', 'own', 'approvals'] as const;
</script>

<AppHead title={t('calendar.title')} />

<div class="space-y-4 p-4">
    <Heading level={1} title={heading} description={t('calendar.week.period', { first: dateOf(days[0]), last: dateOf(days[6]) })} />

    <CalendarControls
        {view}
        {views}
        {query}
        {address}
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
        <nav aria-label={t('calendar.navigation')} class="flex flex-wrap gap-1" data-test="week-navigation">
            {#each navigation as [step, key] (step)}
                <a href={moveTo(steps[step])} class="rounded-md border border-input px-2.5 py-1.5 text-sm hover:bg-accent" data-test={`step-${step}`}>{t(key)}</a>
            {/each}
            <a href={moveTo(null)} class="rounded-md border border-input px-2.5 py-1.5 text-sm hover:bg-accent" data-test="step-today">{t('calendar.step.today')}</a>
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
        {#each weekToggles as key (key)}
            <label class="flex h-9 items-center gap-2 text-sm">
                {t(`calendar.toggle.${key}`)}
                <Switch checked={toggles[key]} onclick={() => toggle(key)} data-test={`toggle-${key}`} />
            </label>
        {/each}
        {#if absences.offered.length > 0}
            <label class="flex h-9 items-center gap-2 text-sm">
                {t('calendar.toggle.dedupe')}
                <Switch checked={toggles.dedupe} onclick={() => toggle('dedupe')} data-test="toggle-dedupe" />
            </label>
        {/if}
        <Button type="button" variant="outline" onclick={() => window.print()} data-test="calendar-print">{t('calendar.print')}</Button>
    </div>

    <div class="space-y-1 text-sm" role="status" data-test="calendar-statements">
        {#if moved}
            <p data-test="calendar-moved">{t('calendar.moved', { date: dateOf(date) })}</p>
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

    <section aria-labelledby="calendar-week" class="space-y-2">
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
