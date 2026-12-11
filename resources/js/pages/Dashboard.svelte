<script module lang="ts">
    import { dashboard } from '@/routes';

    export const layout = {
        breadcrumbs: [
            {
                title: 'nav.dashboard',
                href: dashboard(),
            },
        ],
    };
</script>

<script lang="ts">
    // The dashboard of the signed-in account (ADR-0108): how the bookings develop, which rooms and
    // days are busy, and the key figures of the moment, each leading to the records behind it.
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import RankedBars from '@/components/dashboard/RankedBars.svelte';
    import WeeklyBookings, {
        type Week,
    } from '@/components/dashboard/WeeklyBookings.svelte';
    import Heading from '@/components/Heading.svelte';
    import { formatting, weekDayName } from '@/lib/format';
    import { t } from '@/lib/i18n';

    type Figure = {
        key: string;
        value: number;
        href: string;
        change: number | null;
    };
    type Trends = {
        weeks: Week[];
        weekdays: { day: number; bookings: number }[];
        rooms: { name: string; this_month: number; last_month: number }[];
    };

    let { figures, trends }: { figures: Figure[]; trends: Trends } = $props();

    const signed = (change: number): string =>
        new Intl.NumberFormat(formatting().locale, {
            signDisplay: 'exceptZero',
        }).format(change);
</script>

<AppHead title={t('nav.dashboard')} />

{#snippet panel(key: string, body: import('svelte').Snippet)}
    <section
        class="space-y-4 rounded-lg border border-border p-4"
        aria-labelledby={`panel-${key}`}
        data-test={`panel-${key}`}
    >
        <div>
            <h2 id={`panel-${key}`} class="text-lg font-medium">
                {t(`dashboard.${key}.title`)}
            </h2>
            <p class="text-sm text-muted-foreground">
                {t(`dashboard.${key}.description`)}
            </p>
        </div>
        {@render body()}
    </section>
{/snippet}

{#snippet weeks()}
    <WeeklyBookings weeks={trends.weeks} />
{/snippet}

{#snippet rooms()}
    {#if trends.rooms.length === 0}
        <p class="text-sm text-muted-foreground">{t('dashboard.rooms.none')}</p>
    {:else}
        <RankedBars
            rows={trends.rooms.map((room) => ({
                name: room.name,
                value: room.this_month,
                note: t('dashboard.rooms.last_month', { count: room.last_month }),
            }))}
        />
    {/if}
{/snippet}

{#snippet weekdays()}
    <RankedBars
        rows={trends.weekdays.map((weekday) => ({
            name: weekDayName(weekday.day, formatting()),
            value: weekday.bookings,
        }))}
    />
{/snippet}

<div class="space-y-6 p-4">
    <Heading level={1} title={t('nav.dashboard')} />

    {@render panel('weeks', weeks)}

    <section aria-label={t('dashboard.figures')}>
        <ul class="flex flex-wrap gap-3">
            {#each figures as figure (figure.key)}
                <li class="min-w-28 flex-1">
                    <Link
                        href={figure.href}
                        class="block h-full rounded-lg border border-border px-3 py-2 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        data-test={`figure-${figure.key}`}
                    >
                        <span class="block text-sm text-muted-foreground">
                            {t(`dashboard.figure.${figure.key}`)}
                        </span>
                        <span class="block text-2xl font-semibold">{figure.value}</span>
                        {#if figure.change !== null}
                            <span class="block text-xs text-muted-foreground">
                                {t(`dashboard.change.${figure.key}`, { change: signed(figure.change) })}
                            </span>
                        {/if}
                    </Link>
                </li>
            {/each}
        </ul>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        {@render panel('rooms', rooms)}
        {@render panel('weekdays', weekdays)}
    </div>
</div>
