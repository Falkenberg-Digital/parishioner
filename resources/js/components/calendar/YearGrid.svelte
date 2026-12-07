<script lang="ts">
    // The grid of the year view (ADR-0085 item 21, FR-CAL-012 to FR-CAL-018): one column per month,
    // each a labelled region with thirty-one positions; a position that is no date of its month is
    // empty and offers nothing. A date names its day number and weekday, the number of bookings that
    // occupy it, its calendar day entries and absences as text and, with labels on, its first two
    // bookings. It is a link that selects the date for the summary below the grid. Weekends are shaded
    // and dashed; in heat mode the shade follows the bookings that start on the day, and a highlighted
    // day also has a heavy border and a bold count, so that colour never stands alone.
    import { heatOf, yearMonths } from '@/lib/calendar';
    import type { DayTally } from '@/lib/calendar';
    import { formatting, monthOnly, weekDayName, weekDayShort } from '@/lib/format';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { t, tc } from '@/lib/i18n';
    import { fillViewport } from '@/lib/fill';
    import { cn } from '@/lib/utils';

    let {
        year,
        today,
        selected,
        tally,
        heat,
        threshold,
        labels,
        complete,
        entries,
        absences,
        address,
    }: {
        year: number;
        today: string;
        selected: string;
        tally: Record<string, DayTally>;
        /** Whether the view is in heat map mode rather than calendar mode. */
        heat: boolean;
        threshold: number;
        labels: boolean;
        /** The last day counted completely, when the year holds more bookings than the view shows. */
        complete: string | null;
        entries: Record<string, { kind: string; label: string; token: number }[]>;
        absences: Record<string, string[]>;
        address: (day: string) => string;
    } = $props();

    const format = formatting();
    const months = $derived(yearMonths(year));
    const shades = { empty: 'bg-background', normal: 'bg-primary/10', high: 'border-2 border-foreground bg-primary/30' };

    function weekDay(day: string): number {
        const number = new Date(`${day}T12:00:00Z`).getUTCDay();

        return number === 0 ? 7 : number;
    }

    function counted(day: string): boolean {
        return complete === null || day <= complete;
    }

    function dateName(day: string): string {
        return t('calendar.year.date', { weekday: weekDayName(weekDay(day), format), day: Number(day.slice(8)), month: monthOnly(Number(day.slice(5, 7)), format) });
    }

    function shade(day: string): string {
        if (heat) {
            return shades[heatOf(tally[day], threshold)];
        }

        return weekDay(day) >= 6 ? 'bg-muted' : 'bg-background';
    }
</script>

<!-- Twelve months are wider and taller than most screens: the grid scrolls under its month heads and takes the keyboard focus for it. -->
<!-- svelte-ignore a11y_no_noninteractive_tabindex -->
<div
    use:fillViewport
    role="region"
    aria-label={t('calendar.year.grid')}
    tabindex="0"
    class="overflow-auto rounded-lg border border-border print:max-h-none! print:overflow-visible"
    data-test="year-grid"
>
    <div class="grid min-w-max grid-cols-12" style:grid-template-rows="auto repeat(31, auto)">
        {#each months as { month, positions } (month)}
            <section aria-labelledby={`year-month-${month}`} class="row-span-full grid grid-rows-subgrid border-l border-border first:border-l-0" data-test="year-month">
                <h3 id={`year-month-${month}`} class="sticky top-0 z-10 border-b border-border bg-background p-1 text-center text-sm font-medium">{monthOnly(month, format)}</h3>
                <ol class="row-span-31 grid grid-rows-subgrid" aria-labelledby={`year-month-${month}`}>
                    {#each positions as day, index (index)}
                        {#if day === null}
                            <li aria-hidden="true" class="min-h-10 w-24 border-b border-border/40 bg-muted/50" data-test="year-none"></li>
                        {:else}
                            {@const held = tally[day]}
                            {@const level = heatOf(held, threshold)}
                            <li class="w-24 border-b border-border/40">
                                <a
                                    href={address(day)}
                                    aria-current={day === selected ? 'date' : undefined}
                                    title={dateName(day)}
                                    class={cn(
                                        'flex min-h-10 flex-col px-1 py-0.5 text-xs hover:bg-accent',
                                        shade(day),
                                        weekDay(day) >= 6 && 'border-l border-dashed border-border',
                                        day === selected && 'outline-2 -outline-offset-2 outline-ring',
                                    )}
                                    data-test="year-day"
                                    data-day={day}
                                    data-heat={heat ? level : undefined}
                                    data-weekend={weekDay(day) >= 6 ? 'true' : undefined}
                                >
                                    <span class="flex items-baseline gap-1">
                                        <span class="font-medium" aria-hidden="true">{Number(day.slice(8))}</span>
                                        <span aria-hidden="true">{weekDayShort(weekDay(day), format)}</span>
                                        <span class="sr-only">{dateName(day)}</span>
                                        {#if !counted(day)}
                                            <span class="ml-auto text-muted-foreground" data-test="year-uncounted">{t('calendar.year.uncounted')}</span>
                                        {:else if held !== undefined}
                                            <span class={cn('ml-auto', level === 'high' && heat && 'font-bold')} data-test="year-count">
                                                <span aria-hidden="true">{held.occupy}</span>
                                                <span class="sr-only">{tc('calendar.month.count', held.occupy)}</span>
                                            </span>
                                        {/if}
                                    </span>
                                    {#if heat && counted(day)}
                                        <span class="sr-only">{t(`calendar.year.heat.${level}`, { threshold })}</span>
                                    {/if}
                                    {#if day === today}
                                        <span class="truncate font-medium text-primary">{t('calendar.today')}</span>
                                    {/if}
                                    {#each entries[day] ?? [] as entry (entry.kind + entry.label)}
                                        <span class="truncate" data-test="year-entry"><ValueMarker label={t('calendar.entry', { kind: t(`calendar.day.${entry.kind}`), label: entry.label })} token={entry.token} /></span>
                                    {/each}
                                    {#if (absences[day] ?? []).length > 0}
                                        <span class="truncate text-muted-foreground" data-test="year-absence">{t('calendar.year.absent', { types: (absences[day] ?? []).join(', ') })}</span>
                                    {/if}
                                    {#if labels && held !== undefined}
                                        {#each held.bookings.slice(0, 2) as booking (booking.id)}
                                            <span class={cn('truncate', booking.cancelled && 'line-through')} data-test="year-label">{booking.title}</span>
                                        {/each}
                                    {/if}
                                </a>
                            </li>
                        {/if}
                    {/each}
                </ol>
            </section>
        {/each}
    </div>
</div>
