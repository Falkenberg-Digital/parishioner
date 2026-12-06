<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import ResourceAvailability from '@/components/bookings/ResourceAvailability.svelte';
    import type { Resource } from '@/components/bookings/ResourceAvailability.svelte';
    import Heading from '@/components/Heading.svelte';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/bookings';

    let {
        booking,
        resources,
        mayMaintain,
    }: {
        booking: { id: number; kind: string; title: string; start: number; end: number; deleted: boolean };
        resources: Resource[];
        mayMaintain: boolean;
    } = $props();
</script>

<AppHead title={`${t('availability.title')}: ${booking.title}`} />

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} title={t('availability.title')} description={t('availability.description')} />

    <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm" data-test="availability-booking">
        <dt class="text-muted-foreground">{t(`bookings.kind.${booking.kind}`)}</dt>
        <dd>
            <Link href={show(booking.id)} class="inline-flex min-h-6 items-center font-medium underline underline-offset-4">
                {booking.title}
            </Link>
        </dd>
        <dt class="text-muted-foreground">{t('availability.time_span')}</dt>
        <dd>{formatDateTime(booking.start, formatting())} – {formatDateTime(booking.end, formatting())}</dd>
    </dl>

    {#if booking.deleted}
        <p class="text-sm text-muted-foreground">{t('availability.deleted')}</p>
    {:else if resources.length === 0}
        <p class="text-sm text-muted-foreground">{t('availability.none')}</p>
    {:else}
        <div class="divide-y divide-border border-y border-border">
            {#each resources as resource (`${resource.kind}-${resource.id}`)}
                <ResourceAvailability {resource} {mayMaintain} />
            {/each}
        </div>
    {/if}

    <p class="text-sm">
        <Link href={show(booking.id)} class="inline-flex min-h-6 items-center underline underline-offset-4">
            {t('availability.back')}
        </Link>
    </p>
</div>
