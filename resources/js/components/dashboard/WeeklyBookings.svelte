<script lang="ts" module>
    export type Week = {
        first: string;
        events: number;
        rentals: number;
        blocked_periods: number;
        last_year: number | null;
    };
</script>

<script lang="ts">
    // Bookings per week around the current one (ADR-0108): columns by kind, the same weeks a year
    // ago as a line, and the same numbers as a table.
    import { formatDate, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';

    let { weeks }: { weeks: Week[] } = $props();

    const KINDS = [
        { key: 'events', fill: 'fill-chart-1', swatch: 'bg-chart-1' },
        { key: 'rentals', fill: 'fill-chart-2', swatch: 'bg-chart-2' },
        { key: 'blocked_periods', fill: 'fill-chart-3', swatch: 'bg-chart-3' },
    ] as const;
    const HEIGHT = 240;
    const LEFT = 36;
    const TOP = 24;
    const BOTTOM = 216;
    const LABEL_WIDTH = 96;
    const TOOLTIP = 208;

    let width = $state(0);
    let active = $state<number | null>(null);

    const total = (week: Week): number =>
        week.events + week.rentals + week.blocked_periods;
    const day = (first: string): string =>
        formatDate(Date.parse(`${first}T12:00:00Z`) / 1000, formatting());

    const compared = $derived(weeks.some((week) => week.last_year !== null));
    const empty = $derived(
        !compared && weeks.every((week) => total(week) === 0),
    );
    const highest = $derived(
        Math.max(1, ...weeks.flatMap((week) => [total(week), week.last_year ?? 0])),
    );
    /** The smallest clean step that needs at most four lines above zero. */
    const step = $derived.by(() => {
        for (let power = 1; ; power *= 10) {
            for (const factor of [1, 2, 5]) {
                if (highest / (factor * power) <= 4) {
                    return factor * power;
                }
            }
        }
    });
    const top = $derived(Math.ceil(highest / step) * step);
    const ticks = $derived(
        Array.from({ length: top / step + 1 }, (_, index) => index * step),
    );
    const plot = $derived(width === 0 ? 800 : width);
    const band = $derived((plot - LEFT) / weeks.length);
    const bar = $derived(Math.max(2, Math.min(24, band - 4)));
    const middle = $derived(Math.floor(weeks.length / 2));
    /** Every how many weeks a date fits below the columns, counted from the current week. */
    const spacing = $derived(Math.max(1, Math.ceil(LABEL_WIDTH / band)));

    const x = (index: number): number => LEFT + band * (index + 0.5);
    const y = (value: number): number =>
        BOTTOM - (value / top) * (BOTTOM - TOP);

    /** The parts of a column from the baseline up, with a gap between two that touch. */
    function parts(week: Week) {
        let below = 0;
        const shown = KINDS.filter((kind) => week[kind.key] > 0);

        return shown.map((kind, index) => {
            const start = y(below);
            below += week[kind.key];
            const end = y(below);
            const last = index === shown.length - 1;

            return {
                kind,
                last,
                end: last ? end : Math.min(end + 2, start - 1),
                start,
            };
        });
    }

    /** A part of a column; the end of the column is rounded, its foot is not. */
    function shape(index: number, start: number, end: number, last: boolean): string {
        const left = x(index) - bar / 2;
        const right = left + bar;
        const radius = last ? Math.min(4, bar / 2, start - end) : 0;

        return `M${left},${start}V${end + radius}Q${left},${end} ${left + radius},${end}H${right - radius}Q${right},${end} ${right},${end + radius}V${start}Z`;
    }

    const line = $derived(
        weeks.map((week, index) => `${x(index)},${y(week.last_year ?? 0)}`).join(' '),
    );

    function point(event: PointerEvent & { currentTarget: SVGSVGElement }): void {
        const at =
            event.clientX - event.currentTarget.getBoundingClientRect().left;
        const index = Math.floor((at - LEFT) / band);
        active = index >= 0 && index < weeks.length ? index : null;
    }
</script>

{#snippet key(swatch: string, label: string)}
    <span class="flex items-center gap-2">
        <span class={['size-2.5 rounded-sm', swatch]} aria-hidden="true"></span>
        {label}
    </span>
{/snippet}

{#snippet lineKey()}
    <span class="flex items-center gap-2">
        <span class="h-0.5 w-4 bg-muted-foreground" aria-hidden="true"></span>
        {t('dashboard.weeks.last_year')}
    </span>
{/snippet}

{#if empty}
    <p class="text-sm text-muted-foreground" data-test="no-bookings">
        {t('dashboard.weeks.none')}
    </p>
{:else}
    <div class="space-y-3">
        <div
            class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted-foreground"
            data-test="legend"
        >
            {#each KINDS as kind (kind.key)}
                {@render key(kind.swatch, t(`dashboard.weeks.${kind.key}`))}
            {/each}
            {#if compared}
                {@render lineKey()}
            {/if}
        </div>

        <div class="relative" bind:clientWidth={width}>
            <svg
                role="img"
                aria-label={t('dashboard.weeks.title')}
                width="100%"
                height={HEIGHT}
                onpointermove={point}
                onpointerleave={() => (active = null)}
                data-test="weekly-bookings"
            >
                <rect
                    x={x(middle) - band / 2}
                    y={TOP}
                    width={band}
                    height={BOTTOM - TOP}
                    class="fill-muted"
                />
                <text
                    x={x(middle)}
                    y={TOP - 8}
                    text-anchor="middle"
                    class="fill-muted-foreground text-xs"
                >
                    {t('dashboard.weeks.current')}
                </text>
                {#each ticks as tick (tick)}
                    <line
                        x1={LEFT}
                        x2={plot}
                        y1={y(tick)}
                        y2={y(tick)}
                        class="stroke-border"
                    />
                    <text
                        x={LEFT - 8}
                        y={y(tick) + 4}
                        text-anchor="end"
                        class="fill-muted-foreground text-xs tabular-nums"
                        >{tick}</text
                    >
                {/each}
                {#each weeks as week, index (week.first)}
                    <g
                        opacity={active === null || active === index ? 1 : 0.5}
                        data-test="week"
                    >
                        {#each parts(week) as part (part.kind.key)}
                            <path
                                d={shape(index, part.start, part.end, part.last)}
                                class={part.kind.fill}
                            />
                        {/each}
                    </g>
                    {#if (index - middle) % spacing === 0 && x(index) - LABEL_WIDTH / 2 > 0 && x(index) + LABEL_WIDTH / 2 < plot}
                        <text
                            x={x(index)}
                            y={BOTTOM + 18}
                            text-anchor="middle"
                            class="fill-muted-foreground text-xs"
                        >
                            {day(week.first)}
                        </text>
                    {/if}
                {/each}
                {#if compared}
                    <polyline
                        points={line}
                        fill="none"
                        stroke-width="2"
                        stroke-linejoin="round"
                        class="stroke-muted-foreground"
                        data-test="last-year"
                    />
                {/if}
            </svg>

            {#if active !== null}
                {@const week = weeks[active]}
                <div
                    class="pointer-events-none absolute top-6 z-10 w-52 space-y-1 rounded-md border border-border bg-popover p-3 text-sm text-popover-foreground shadow-md"
                    style:left="{Math.max(0, Math.min(x(active) + band > plot - TOOLTIP ? x(active) - band - TOOLTIP : x(active) + band, plot - TOOLTIP))}px"
                    data-test="week-details"
                >
                    <p class="font-medium">
                        {t('dashboard.weeks.week', { date: day(week.first) })}
                    </p>
                    {#each KINDS as kind (kind.key)}
                        <p class="flex justify-between gap-4">
                            {@render key(kind.swatch, t(`dashboard.weeks.${kind.key}`))}
                            <span class="tabular-nums">{week[kind.key]}</span>
                        </p>
                    {/each}
                    {#if compared}
                        <p class="flex justify-between gap-4 border-t border-border pt-1">
                            {@render lineKey()}
                            <span class="tabular-nums">{week.last_year}</span>
                        </p>
                    {/if}
                </div>
            {/if}
        </div>

        <details class="text-sm">
            <summary class="cursor-pointer text-muted-foreground">
                {t('dashboard.weeks.table')}
            </summary>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full" data-test="weeks-table">
                    <caption class="sr-only">{t('dashboard.weeks.title')}</caption>
                    <thead>
                        <tr class="border-b border-border text-left">
                            <th scope="col" class="py-1 pr-4 font-medium">{t('dashboard.weeks.first_day')}</th>
                            {#each KINDS as kind (kind.key)}
                                <th scope="col" class="py-1 pr-4 text-right font-medium">{t(`dashboard.weeks.${kind.key}`)}</th>
                            {/each}
                            {#if compared}
                                <th scope="col" class="py-1 text-right font-medium">{t('dashboard.weeks.last_year')}</th>
                            {/if}
                        </tr>
                    </thead>
                    <tbody class="tabular-nums">
                        {#each weeks as week (week.first)}
                            <tr class="border-b border-border">
                                <th scope="row" class="py-1 pr-4 text-left font-normal">{day(week.first)}</th>
                                {#each KINDS as kind (kind.key)}
                                    <td class="py-1 pr-4 text-right">{week[kind.key]}</td>
                                {/each}
                                {#if compared}
                                    <td class="py-1 text-right">{week.last_year}</td>
                                {/if}
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        </details>
    </div>
{/if}
