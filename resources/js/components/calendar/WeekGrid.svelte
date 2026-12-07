<script lang="ts">
    // The grid of the week view (ADR-0085 items 9, 12, 13, 14 and 17): seven day columns over 48
    // half-hour rows of wall time. Each day is a labelled region with its date as a heading and its
    // bookings as a list of links in order of start; the visible head row repeats the date for the
    // eye. Colours stand beside their text and never alone.
    import { StatusBadge } from '@/components/ui/status-badge';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { approvalState, bookingState } from '@/lib/bookings';
    import { layoutWeek, ROWS, wallTime } from '@/lib/calendar';
    import type { Bar, Block, CalendarBooking } from '@/lib/calendar';
    import { formatDate, formatTime, formatting, weekDayName } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { fillViewport } from '@/lib/fill';
    import { show } from '@/routes/bookings';

    let {
        days,
        today,
        bookings,
        split,
        own,
        approvals,
        entries,
        clock,
    }: {
        days: string[];
        today: string;
        bookings: CalendarBooking[];
        split: boolean;
        own: boolean;
        approvals: boolean;
        entries: Record<string, { kind: string; label: string; token: number }[]>;
        clock: Record<string, { skipped?: [number, number]; repeated?: [number, number] }>;
    } = $props();

    /** The height of a half-hour row, in rem. */
    const ROW = 1.5;
    /** The row the grid opens at: 07:00. */
    const OPENS = 14;

    const format = formatting();
    const layout = $derived(layoutWeek(bookings, days, split));
    let scroller = $state<HTMLElement | null>(null);

    // Opens at 07:00, or at the first booking before it (ADR-0085 item 12).
    $effect(() => {
        if (scroller !== null) {
            const first = Math.min(OPENS, ...layout.blocks.map((block) => block.top));
            scroller.scrollTop = first * ROW * parseFloat(getComputedStyle(document.documentElement).fontSize);
        }
    });

    function weekDay(day: string): number {
        const number = new Date(`${day}T12:00:00Z`).getUTCDay();

        return number === 0 ? 7 : number;
    }

    function dateOf(day: string): string {
        return formatDate(Date.parse(`${day}T12:00:00Z`) / 1000, format);
    }

    function title(day: string): string {
        return `${weekDayName(weekDay(day), format)}, ${dateOf(day)}`;
    }

    function blocksOf(index: number): Block[] {
        return layout.blocks
            .filter((block) => block.day === index)
            .sort((a, b) => a.top - b.top || a.booking.start.at - b.booking.start.at || a.booking.id - b.booking.id);
    }

    function time(moment: CalendarBooking['start']): string {
        const shown = formatTime(moment.at, format);

        return moment.offset === null ? shown : t('calendar.time.offset', { time: shown, offset: moment.offset });
    }

    /** The times of a booking's part in one day, or of a bar: the start where it begins, the end where it ends. */
    function times(booking: CalendarBooking, before: boolean, after: boolean): string {
        const start = before ? t('calendar.time.earlier') : time(booking.start);
        const end = after ? t('calendar.time.later') : time(booking.end);

        return t('calendar.time.range', { start, end });
    }

    function statusOf(booking: CalendarBooking): { text: string; tone: 'neutral' | 'info' | 'success' | 'warning' | 'danger' } | null {
        return bookingState({ status: booking.status, rentalStatus: null }, t);
    }

    function skipped(day: string): { top: number; bottom: number } | null {
        const range = clock[day]?.skipped;

        return range === undefined ? null : { top: Math.floor(range[0] / 30), bottom: Math.ceil(range[1] / 30) };
    }

    const hours = Array.from({ length: ROWS / 2 }, (_, hour) => hour);
</script>

{#snippet details(booking: CalendarBooking, before: boolean, after: boolean)}
    <span class="block truncate font-medium">{booking.title}</span>
    <span class="block truncate">{times(booking, before, after)}</span>
    {#if booking.rooms.length > 0}
        <span class="block truncate">{booking.rooms.join(', ')}</span>
    {/if}
    <span class="flex flex-wrap items-center gap-1">
        <span>{t(`bookings.kind.${booking.kind}`)}</span>
        {#if statusOf(booking) !== null}
            <StatusBadge label={statusOf(booking)?.text ?? ''} tone={statusOf(booking)?.tone} />
        {/if}
        {#if booking.colour !== null}
            <ValueMarker label={booking.colour.label} token={booking.colour.token} />
        {/if}
        {#if own && booking.mine}
            <StatusBadge label={t('calendar.mine')} tone="info" />
        {/if}
    </span>
    {#if approvals}
        {#if booking.roomApproval !== null}
            <span class="block truncate">{t('calendar.approval.rooms', { state: t(approvalState(booking.roomApproval).label) })}</span>
        {/if}
        {#if booking.equipmentApproval !== null}
            <span class="block truncate">{t('calendar.approval.equipment', { state: t(approvalState(booking.equipmentApproval).label) })}</span>
        {/if}
    {/if}
{/snippet}

<div class="overflow-hidden rounded-lg border border-border print:overflow-visible" data-test="week-grid">
    <!-- One scrolled area holds the day heads and the hours, so that a scrollbar never shifts the
         columns against their heads; it takes the keyboard focus, so that a keyboard alone scrolls it. -->
    <!-- svelte-ignore a11y_no_noninteractive_tabindex -->
    <div
        bind:this={scroller}
        use:fillViewport
        role="region"
        aria-label={t('calendar.week.hours')}
        tabindex="0"
        class="overflow-y-auto print:max-h-none! print:overflow-visible" data-test="week-scroller">
        <div class="sticky top-0 z-20 bg-background">
            <!-- The head row is for the eye; each day region below carries its own heading. -->
            <div class="grid grid-cols-[3.5rem_repeat(7,minmax(0,1fr))] border-b border-border" aria-hidden="true">
                <div></div>
                {#each days as day (day)}
                    <div class="border-l border-border p-1.5 text-xs" data-test="day-head">
                        <div class="font-medium">{title(day)}</div>
                        {#if day === today}
                            <div class="font-medium text-primary">{t('calendar.today')}</div>
                        {/if}
                        {#each entries[day] ?? [] as entry (entry.kind + entry.label)}
                            <ValueMarker class="flex" label={t('calendar.entry', { kind: t(`calendar.day.${entry.kind}`), label: entry.label })} token={entry.token} />
                        {/each}
                        {#if clock[day]?.skipped}
                            <div class="text-muted-foreground">{t('calendar.clock.forward')}</div>
                        {/if}
                        {#if clock[day]?.repeated}
                            <div class="text-muted-foreground">{t('calendar.clock.back')}</div>
                        {/if}
                    </div>
                {/each}
            </div>

            {#if layout.bars.length > 0}
                <section aria-labelledby="week-bars" class="border-b border-border">
                    <h3 id="week-bars" class="sr-only">{t('calendar.bars')}</h3>
                    <ul class="grid grid-cols-[3.5rem_repeat(7,minmax(0,1fr))] gap-y-1 py-1" data-test="week-bars">
                        {#each [...layout.bars].sort((a: Bar, b: Bar) => a.lane - b.lane || a.first - b.first) as bar (bar.booking.id)}
                            <li style:grid-column={`${bar.first + 2} / ${bar.last + 3}`} style:grid-row={bar.lane + 1} class="min-w-0 px-0.5">
                                <a
                                    href={show(bar.booking.id).url}
                                    class="block rounded-md border border-border bg-card p-1 text-xs hover:bg-accent"
                                    data-test="booking-bar"
                                >
                                    {@render details(bar.booking, bar.before, bar.after)}
                                </a>
                            </li>
                        {/each}
                    </ul>
                </section>
            {/if}
        </div>
        <div class="relative grid grid-cols-[3.5rem_repeat(7,minmax(0,1fr))]" style:height={`${ROWS * ROW}rem`}>
            <div aria-hidden="true" class="relative">
                {#each hours as hour (hour)}
                    <div class="absolute right-1 text-xs text-muted-foreground" style:top={`${hour * 2 * ROW}rem`}>{wallTime(hour * 60)}</div>
                {/each}
            </div>
            {#each days as day, index (day)}
                <section aria-labelledby={`day-${day}`} class="relative border-l border-border" data-test="day" data-day={day}>
                    <h3 id={`day-${day}`} class="sr-only">
                        {title(day)}{day === today ? `, ${t('calendar.today')}` : ''}
                    </h3>
                    {#if (entries[day] ?? []).length > 0}
                        <p class="sr-only">
                            {(entries[day] ?? []).map((entry) => t('calendar.entry', { kind: t(`calendar.day.${entry.kind}`), label: entry.label })).join('; ')}
                        </p>
                    {/if}
                    {#each hours as hour (hour)}
                        <div aria-hidden="true" class="absolute inset-x-0 border-t border-border/50" style:top={`${hour * 2 * ROW}rem`}></div>
                    {/each}
                    {#if skipped(day) !== null}
                        <div
                            class="absolute inset-x-0 bg-muted p-1 text-xs text-muted-foreground"
                            style:top={`${(skipped(day)?.top ?? 0) * ROW}rem`}
                            style:height={`${((skipped(day)?.bottom ?? 0) - (skipped(day)?.top ?? 0)) * ROW}rem`}
                            data-test="skipped-hour"
                        >
                            {t('calendar.clock.skipped')}
                        </div>
                    {/if}
                    {#if blocksOf(index).length > 0}
                        <ul>
                            {#each blocksOf(index) as block (block.booking.id)}
                                <li
                                    class="absolute px-0.5"
                                    style:top={`${block.top * ROW}rem`}
                                    style:height={`${(block.bottom - block.top) * ROW}rem`}
                                    style:left={`${(block.column / block.columns) * 100}%`}
                                    style:width={`${100 / block.columns}%`}
                                >
                                    <a
                                        href={show(block.booking.id).url}
                                        class="block h-full overflow-hidden rounded-md border border-border bg-card p-1 text-xs hover:z-10 hover:h-auto hover:min-h-full hover:bg-accent focus:z-10 focus:h-auto focus:min-h-full"
                                        data-test="booking-block"
                                        data-booking={block.booking.id}
                                    >
                                        {@render details(block.booking, block.before, block.after)}
                                    </a>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>
            {/each}
        </div>
    </div>
</div>
