<script lang="ts" module>
    import type { Snippet } from 'svelte';
    import type { CalendarBooking } from '@/lib/calendar';

    /** A row of the month view: its heading, a line below it, and the bookings it shows. */
    export type MonthRow = {
        key: string;
        heading: string;
        detail?: string;
        bookings: CalendarBooking[];
    };
</script>

<script lang="ts">
    // The grid of the month view (ADR-0085 item 19, FR-CAL-024 to FR-CAL-034): one column per day,
    // each headed by its day number and weekday, with today and the calendar day entries named as
    // text; one row per list or resource, each a labelled region whose bookings are bars in lanes,
    // as a list of links in order of start. Weekends are shaded and bordered, so that they differ
    // without colour; a solid line opens each week at the tenant's first day of the week.
    import { ValueMarker } from '@/components/ui/value-marker';
    import { bookingState } from '@/lib/bookings';
    import { layoutBars } from '@/lib/calendar';
    import type { Bar } from '@/lib/calendar';
    import { formatDateTime, formatting, weekDayName, weekDayShort } from '@/lib/format';
    import { t, tc } from '@/lib/i18n';
    import { cn } from '@/lib/utils';
    import { fillViewport } from '@/lib/fill';
    import { show } from '@/routes/bookings';

    let {
        days,
        today,
        rows,
        titles,
        entries,
        head,
    }: {
        days: string[];
        today: string;
        rows: MonthRow[];
        titles: boolean;
        entries: Record<string, { kind: string; label: string; token: number }[]>;
        /** What the head of a row offers below its heading, such as its list selector. */
        head?: Snippet<[MonthRow]>;
    } = $props();

    const format = formatting();
    const columns = $derived(`12rem repeat(${days.length}, minmax(3rem, 1fr))`);
    const laid = $derived(rows.map((row) => ({ row, ...layoutBars(row.bookings, days) })));

    function weekDay(day: string): number {
        const number = new Date(`${day}T12:00:00Z`).getUTCDay();

        return number === 0 ? 7 : number;
    }

    function weekend(day: string): boolean {
        return weekDay(day) >= 6;
    }

    function times(bar: Bar): string {
        const start = bar.before ? t('calendar.time.earlier') : formatDateTime(bar.booking.start.at, format);
        const end = bar.after ? t('calendar.time.later') : formatDateTime(bar.booking.end.at, format);

        return t('calendar.time.range', { start, end });
    }

    /** The time and state of a bar, which its name gives after the title and the colour. */
    function details(bar: Bar): string {
        const state = bookingState({ status: bar.booking.status, rentalStatus: null }, t);

        return state === null ? times(bar) : t('calendar.month.details', { time: times(bar), state: state.text });
    }

    /** The summary of a bar as its tooltip. */
    function summary(bar: Bar): string {
        return t('calendar.month.bar', { title: bar.booking.title, details: details(bar) });
    }

    function ordered(bars: Bar[]): Bar[] {
        return [...bars].sort((a, b) => a.booking.start.at - b.booking.start.at || a.booking.id - b.booking.id);
    }
</script>

<!-- The month is wider and taller than most screens: the grid scrolls in both directions under its day heads and takes the keyboard focus for it. -->
<!-- svelte-ignore a11y_no_noninteractive_tabindex -->
<div
    use:fillViewport
    role="region"
    aria-label={t('calendar.month.grid')}
    tabindex="0"
    class="overflow-auto rounded-lg border border-border print:max-h-none! print:overflow-visible"
    data-test="month-grid"
>
    <div class="min-w-max">
        <div class="sticky top-0 z-20 grid border-b border-border bg-background" style:grid-template-columns={columns}>
            <div></div>
            <ol style:grid-column="2 / -1" class="grid grid-cols-subgrid" aria-label={t('calendar.month.days')}>
                {#each days as day (day)}
                    <li
                        class={cn(
                            'min-w-0 border-l p-1 text-xs',
                            weekDay(day) === format.weekStart ? 'border-border' : 'border-border/40',
                            weekend(day) && 'border-dashed bg-muted',
                        )}
                        title={weekDayName(weekDay(day), format)}
                        data-test="month-day"
                        data-day={day}
                        data-weekend={weekend(day) ? 'true' : undefined}
                    >
                        <span class="block font-medium">{Number(day.slice(8))}</span>
                        <span class="block truncate">{weekDayShort(weekDay(day), format)}</span>
                        {#if day === today}
                            <span class="block truncate font-medium text-primary" data-test="month-today">{t('calendar.today')}</span>
                        {/if}
                        {#each entries[day] ?? [] as entry (entry.kind + entry.label)}
                            <span class="block truncate" title={entry.label}
                                ><ValueMarker label={t('calendar.entry', { kind: t(`calendar.day.${entry.kind}`), label: entry.label })} token={entry.token} /></span
                            >
                        {/each}
                    </li>
                {/each}
            </ol>
        </div>

        {#each laid as { row, bars, lanes } (row.key)}
            <section aria-labelledby={`month-row-${row.key}`} class="grid border-b border-border last:border-b-0" style:grid-template-columns={columns} data-test="month-row" data-row={row.key}>
                <div class="sticky left-0 z-10 space-y-1 border-r border-border bg-background p-2 text-sm">
                    <h3 id={`month-row-${row.key}`} class="font-medium">{row.heading}</h3>
                    {#if row.detail !== undefined}
                        <p class="text-xs text-muted-foreground">{row.detail}</p>
                    {/if}
                    {@render head?.(row)}
                    <p class="text-xs text-muted-foreground" data-test="month-row-count">{tc('calendar.month.count', bars.length)}</p>
                </div>
                <div aria-hidden="true" style:grid-column="2 / -1" class="row-start-1 grid grid-cols-subgrid">
                    {#each days as day (day)}
                        <div
                            class={cn(
                                'border-l',
                                weekDay(day) === format.weekStart ? 'border-border' : 'border-border/40',
                                weekend(day) && 'border-dashed bg-muted',
                            )}
                        ></div>
                    {/each}
                </div>
                {#if bars.length > 0}
                    <ul
                        style:grid-column="2 / -1"
                        class="row-start-1 grid grid-cols-subgrid gap-y-1 py-1"
                        style:grid-template-rows={`repeat(${lanes}, auto)`}
                    >
                        {#each ordered(bars) as bar (bar.booking.id)}
                            <li style:grid-column={`${bar.first + 1} / ${bar.last + 2}`} style:grid-row={bar.lane + 1} class="min-w-0 px-0.5">
                                <a
                                    href={show(bar.booking.id).url}
                                    title={summary(bar)}
                                    class={cn(
                                        'flex min-h-6 items-center gap-1 overflow-hidden rounded-md border border-border bg-card px-1 text-xs hover:bg-accent',
                                        bar.before && 'rounded-l-none border-l-2 border-l-foreground',
                                        bar.after && 'rounded-r-none border-r-2 border-r-foreground',
                                    )}
                                    data-test="month-bar"
                                    data-booking={bar.booking.id}
                                >
                                    {#if titles}
                                        <span class={cn('truncate', bar.booking.cancelled && 'line-through')} data-test="month-bar-title">{bar.booking.title}</span>
                                    {:else}
                                        <span class="sr-only">{bar.booking.title}</span>
                                    {/if}
                                    {#if bar.booking.colour !== null}
                                        <ValueMarker label={bar.booking.colour.label} token={bar.booking.colour.token} class="shrink-0" />
                                    {/if}
                                    <span class="sr-only">{details(bar)}</span>
                                </a>
                            </li>
                        {/each}
                    </ul>
                {:else}
                    <p style:grid-column="2 / -1" class="row-start-1 p-2 text-xs text-muted-foreground">{t('calendar.month.row_empty')}</p>
                {/if}
            </section>
        {/each}
    </div>
</div>
