<script lang="ts">
    // An info monitor (FR-PUB-059, FR-LST-065, ADR-0101 items 4 and 5): the bookings of one saved list
    // that have not ended, on a screen in the building. It shows one booking large at a time and the
    // next ones below, moves on every ten seconds and fetches the list again every minute.
    import { router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { formatDate, formatTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';

    type Shown = {
        title: string;
        shortTitle: string | null;
        topic: string | null;
        start: number;
        end: number;
        rooms: string[];
        organizer: string | null;
    };

    let { tenant, bookings }: { tenant: string; bookings: Shown[] } = $props();

    const format = formatting();
    const ROTATE = 10_000;
    const RELOAD = 60_000;
    const FOLLOWING = 4;

    let position = $state(0);
    const current = $derived(bookings.length === 0 ? null : bookings[position % bookings.length]);
    const following = $derived(
        bookings.length < 2 ? [] : Array.from({ length: Math.min(FOLLOWING, bookings.length - 1) }, (_, step) => bookings[(position + step + 1) % bookings.length]),
    );

    const sameDay = (first: number, second: number) => formatDate(first, format) === formatDate(second, format);
    const when = (booking: Shown) =>
        sameDay(booking.start, booking.end)
            ? `${formatDate(booking.start, format)} ${formatTime(booking.start, format)} – ${formatTime(booking.end, format)}`
            : `${formatDate(booking.start, format)} ${formatTime(booking.start, format)} – ${formatDate(booking.end, format)} ${formatTime(booking.end, format)}`;

    onMount(() => {
        const rotate = setInterval(() => (position = bookings.length === 0 ? 0 : (position + 1) % bookings.length), ROTATE);
        const reload = setInterval(() => router.reload({ only: ['bookings'] }), RELOAD);

        return () => {
            clearInterval(rotate);
            clearInterval(reload);
        };
    });
</script>

<AppHead title={tenant} />

<main class="flex min-h-screen flex-col gap-8 p-8" data-test="monitor">
    <header>
        <p class="text-2xl text-muted-foreground" data-test="monitor-tenant">{tenant}</p>
    </header>

    {#if current === null}
        <p class="text-3xl text-muted-foreground" data-test="monitor-none">{t('monitor.none')}</p>
    {:else}
        <section class="space-y-3" aria-live="polite" data-test="monitor-current">
            <h1 class="text-5xl font-semibold">{current.title}</h1>
            {#if current.topic}
                <p class="text-3xl">{current.topic}</p>
            {/if}
            <p class="text-3xl" data-test="monitor-when">{when(current)}</p>
            {#if current.rooms.length > 0}
                <p class="text-3xl text-muted-foreground">{current.rooms.join(', ')}</p>
            {/if}
            {#if current.organizer}
                <p class="text-2xl text-muted-foreground">{t('monitor.organizer', { name: current.organizer })}</p>
            {/if}
        </section>

        {#if following.length > 0}
            <section class="space-y-2 border-t border-border pt-6">
                <h2 class="text-xl text-muted-foreground">{t('monitor.next')}</h2>
                <ul class="space-y-2">
                    {#each following as booking, step (step)}
                        <li class="flex flex-wrap gap-x-6 text-2xl" data-test="monitor-following">
                            <span class="font-medium">{booking.shortTitle ?? booking.title}</span>
                            <span>{when(booking)}</span>
                            {#if booking.rooms.length > 0}
                                <span class="text-muted-foreground">{booking.rooms.join(', ')}</span>
                            {/if}
                        </li>
                    {/each}
                </ul>
            </section>
        {/if}
    {/if}
</main>
