<script lang="ts">
    // The grid of the day-by-resource view (ADR-0085 item 20, FR-CAL-049 to FR-CAL-055): one column
    // per room or piece of equipment over the 48 half-hour rows of one day. Each column is a
    // labelled region with its name as a heading, its bookings as a list of links in order of start,
    // and its free time as a list; a free run is a link that starts a new booking for it when the
    // reader may create one. Conflicts, blocked periods, a tight turnaround and the time a booking of
    // a coupled room takes are named as text.
    import { StatusBadge } from '@/components/ui/status-badge';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { bookingState } from '@/lib/bookings';
    import { freeRuns, layoutDay, ROWS, rowsOf, slotTimes, wallTime } from '@/lib/calendar';
    import type { Block, CalendarBooking, Rows } from '@/lib/calendar';
    import { formatTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { fillViewport } from '@/lib/fill';
    import { create, show } from '@/routes/bookings';

    type Column = { key: string; kind: string; id: number; name: string; active: boolean };
    type Obstruction = { booking: number; type: string; from: number; to: number };

    let {
        day,
        columns,
        bookings,
        conflicts,
        unavailable,
        mayCreate,
        clock,
    }: {
        day: string;
        columns: Column[];
        bookings: CalendarBooking[];
        conflicts: Record<number, string[]>;
        unavailable: Record<string, Obstruction[]>;
        mayCreate: boolean;
        clock: Record<string, { skipped?: [number, number]; repeated?: [number, number] }>;
    } = $props();

    /** The height of a half-hour row, in rem. */
    const ROW = 1.5;
    /** The row the grid opens at: 07:00. */
    const OPENS = 14;

    const format = formatting();
    const keys = $derived(columns.map((column) => column.key));
    const blocks = $derived(layoutDay(bookings, keys, day));
    let scroller = $state<HTMLElement | null>(null);

    $effect(() => {
        if (scroller !== null) {
            const first = Math.min(OPENS, ...blocks.map((block) => block.top));
            scroller.scrollTop = first * ROW * parseFloat(getComputedStyle(document.documentElement).fontSize);
        }
    });

    function blocksOf(index: number): Block[] {
        return blocks.filter((block) => block.day === index).sort((a, b) => a.top - b.top || a.booking.start.at - b.booking.start.at || a.booking.id - b.booking.id);
    }

    /** The time a booking the column does not show takes from it: through a coupling, or a booking the reader does not see. */
    function hidden(index: number): (Obstruction & Rows)[] {
        const shown = new Set(blocksOf(index).map((block) => block.booking.id));

        return (unavailable[columns[index].key] ?? [])
            .filter((obstruction) => obstruction.type !== 'tight' && !shown.has(obstruction.booking))
            .map((obstruction) => ({ ...obstruction, ...rowsOf(obstruction.from, obstruction.to) }));
    }

    function tight(index: number): boolean {
        return (unavailable[columns[index].key] ?? []).some((obstruction) => obstruction.type === 'tight');
    }

    function skipped(): Rows | null {
        const range = clock[day]?.skipped;

        return range === undefined ? null : rowsOf(range[0], range[1]);
    }

    function free(index: number): Rows[] {
        const taken: Rows[] = [
            ...blocksOf(index).map((block) => ({ top: block.top, bottom: block.bottom })),
            ...(unavailable[columns[index].key] ?? []).filter((obstruction) => obstruction.type !== 'tight').map((obstruction) => rowsOf(obstruction.from, obstruction.to)),
        ];
        const gap = skipped();

        return freeRuns(gap === null ? taken : [...taken, gap]);
    }

    function slot(column: Column, run: Rows): string {
        const { start, end } = slotTimes(day, run);

        return create({ query: { start, end, [column.kind]: String(column.id) } }).url;
    }

    function runText(run: Rows): string {
        return t('calendar.time.range', { start: wallTime(run.top * 30), end: wallTime(Math.min(run.bottom, ROWS) * 30) });
    }

    function time(moment: CalendarBooking['start']): string {
        const shown = formatTime(moment.at, format);

        return moment.offset === null ? shown : t('calendar.time.offset', { time: shown, offset: moment.offset });
    }

    function times(block: Block): string {
        return t('calendar.time.range', {
            start: block.before ? t('calendar.time.earlier') : time(block.booking.start),
            end: block.after ? t('calendar.time.later') : time(block.booking.end),
        });
    }

    function statusOf(booking: CalendarBooking): { text: string; tone: 'neutral' | 'info' | 'success' | 'warning' | 'danger' } | null {
        return bookingState({ status: booking.status, rentalStatus: null }, t);
    }

    const hours = Array.from({ length: ROWS / 2 }, (_, hour) => hour);
    const grid = $derived(`3.5rem repeat(${columns.length}, minmax(9rem, 1fr))`);
</script>

<!-- One scrolled area holds the column heads, the hours and the free time, so that a scrollbar never
     shifts the columns against their heads; it takes the keyboard focus, so that a keyboard alone scrolls it. -->
<!-- svelte-ignore a11y_no_noninteractive_tabindex -->
<div
    bind:this={scroller}
    use:fillViewport
    role="region"
    aria-label={t('calendar.day.hours')}
    tabindex="0"
    class="overflow-auto rounded-lg border border-border print:max-h-none! print:overflow-visible"
    data-test="day-grid"
>
    <div class="min-w-max">
        <!-- The head row is for the eye; each column region below carries its own heading. -->
        <div class="sticky top-0 z-20 grid border-b border-border bg-background" style:grid-template-columns={grid} aria-hidden="true">
            <div></div>
            {#each columns as column (column.key)}
                <div class="border-l border-border p-1.5 text-xs font-medium" data-test="column-head">
                    {column.active ? column.name : t('calendar.resource.inactive', { name: column.name })}
                </div>
            {/each}
        </div>

        <div data-test="day-scroller">
            <div class="relative grid" style:grid-template-columns={grid} style:height={`${ROWS * ROW}rem`}>
                <div aria-hidden="true" class="relative">
                    {#each hours as hour (hour)}
                        <div class="absolute right-1 text-xs text-muted-foreground" style:top={`${hour * 2 * ROW}rem`}>{wallTime(hour * 60)}</div>
                    {/each}
                </div>
                {#each columns as column, index (column.key)}
                    <section aria-labelledby={`column-${column.key}`} class="relative border-l border-border" data-test="column" data-column={column.key}>
                        <h3 id={`column-${column.key}`} class="sr-only">{column.active ? column.name : t('calendar.resource.inactive', { name: column.name })}</h3>
                        {#each hours as hour (hour)}
                            <div aria-hidden="true" class="absolute inset-x-0 border-t border-border/50" style:top={`${hour * 2 * ROW}rem`}></div>
                        {/each}
                        {#if mayCreate}
                            <!-- Each free half hour starts a booking for the pointer; the list below offers the same to the keyboard. -->
                            {#each free(index) as run (run.top)}
                                {#each Array.from({ length: run.bottom - run.top }, (_, offset) => run.top + offset) as row (row)}
                                    <a
                                        href={slot(column, { top: row, bottom: row + 1 })}
                                        tabindex="-1"
                                        aria-hidden="true"
                                        class="absolute inset-x-0 hover:bg-accent"
                                        style:top={`${row * ROW}rem`}
                                        style:height={`${ROW}rem`}
                                        data-test="free-cell"
                                    ></a>
                                {/each}
                            {/each}
                        {/if}
                        {#if skipped() !== null}
                            <div
                                class="absolute inset-x-0 bg-muted p-1 text-xs text-muted-foreground"
                                style:top={`${(skipped()?.top ?? 0) * ROW}rem`}
                                style:height={`${((skipped()?.bottom ?? 0) - (skipped()?.top ?? 0)) * ROW}rem`}
                            >
                                {t('calendar.clock.skipped')}
                            </div>
                        {/if}
                        {#each hidden(index) as obstruction (obstruction.booking)}
                            <div
                                class="absolute inset-x-0 border border-dashed border-border bg-muted p-1 text-xs text-muted-foreground"
                                style:top={`${obstruction.top * ROW}rem`}
                                style:height={`${(obstruction.bottom - obstruction.top) * ROW}rem`}
                                data-test="unavailable"
                            >
                                {t(`calendar.unavailable.${obstruction.type}`, { time: runText(obstruction) })}
                            </div>
                        {/each}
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
                                            <span class="block truncate font-medium">{block.booking.title}</span>
                                            <span class="block truncate">{times(block)}</span>
                                            {#if (block.booking.reason ?? null) !== null}
                                                <span class="block truncate">{t('calendar.blocked', { reason: block.booking.reason ?? '' })}</span>
                                            {/if}
                                            <span class="flex flex-wrap items-center gap-1">
                                                <span>{t(`bookings.kind.${block.booking.kind}`)}</span>
                                                {#if statusOf(block.booking) !== null}
                                                    <StatusBadge label={statusOf(block.booking)?.text ?? ''} tone={statusOf(block.booking)?.tone} />
                                                {/if}
                                                {#each conflicts[block.booking.id] ?? [] as conflict (conflict)}
                                                    <StatusBadge label={t(`calendar.conflict.${conflict}`)} tone={conflict === 'taken' || conflict === 'coupled' ? 'danger' : 'warning'} />
                                                {/each}
                                                {#if block.booking.colour !== null}
                                                    <ValueMarker label={block.booking.colour.label} token={block.booking.colour.token} />
                                                {/if}
                                            </span>
                                        </a>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </section>
                {/each}
            </div>
        </div>

        <!-- The free time of each column, for the keyboard and for print. -->
        <div class="grid border-t border-border" style:grid-template-columns={grid}>
            <div></div>
            {#each columns as column, index (column.key)}
                <div class="space-y-1 border-l border-border p-1.5 text-xs" data-test="free-time" data-column={column.key}>
                    <p id={`free-${column.key}`} class="font-medium">
                        {t('calendar.free', { name: column.active ? column.name : t('calendar.resource.inactive', { name: column.name }) })}
                    </p>
                    {#if tight(index)}
                        <p data-test="tight">{t('calendar.unavailable.tight')}</p>
                    {/if}
                    {#if free(index).length === 0}
                        <p>{t('calendar.free.none')}</p>
                    {:else}
                        <ul aria-labelledby={`free-${column.key}`} class="space-y-0.5">
                            {#each free(index) as run (run.top)}
                                <li>
                                    {#if mayCreate}
                                        <a href={slot(column, run)} class="inline-flex min-h-6 items-center underline" data-test="free-run">{t('calendar.free.book', { time: runText(run) })}</a>
                                    {:else}
                                        {runText(run)}
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </div>
            {/each}
        </div>
    </div>
</div>
