<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { obstacleState, resourceState } from '@/lib/bookings';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/bookings';
    import { index as resources } from '@/routes/resources';

    type Obstacle = { type: string; text: string; booking: number; title: string };
    export type Resource = {
        kind: 'room' | 'equipment';
        id: number;
        code?: string;
        name: string;
        bufferBefore?: number;
        bufferAfter?: number;
        available: boolean;
        obstacles: Obstacle[];
    };

    let { resource, mayMaintain = false }: { resource: Resource; mayMaintain?: boolean } = $props();

    const anchor = $derived(`${resource.kind}-${resource.id}`);
    const state = $derived(resourceState(resource));
</script>

<section id={anchor} aria-labelledby={`${anchor}-name`} class="space-y-2 py-4" data-test="availability-resource">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <h2 id={`${anchor}-name`} class="text-base font-medium">
            {#if resource.code !== undefined}<span class="font-mono">{resource.code}</span>{/if}
            {resource.name}
        </h2>
        <StatusBadge label={t(state.label)} tone={state.tone} />
    </div>
    {#if resource.kind === 'room'}
        <p class="text-sm text-muted-foreground" data-test="availability-buffer">
            {(resource.bufferBefore ?? 0) === 0 && (resource.bufferAfter ?? 0) === 0
                ? t('availability.buffer_none')
                : t('availability.buffer', { before: resource.bufferBefore ?? 0, after: resource.bufferAfter ?? 0 })}
        </p>
    {/if}
    {#if resource.obstacles.length > 0}
        <ul class="space-y-2 text-sm" aria-labelledby={`${anchor}-name`}>
            {#each resource.obstacles as obstacle, index (index)}
                {@const named = obstacleState(obstacle.type)}
                <li class="space-y-1" data-test="availability-obstacle">
                    <StatusBadge label={t(named.label)} tone={named.tone} />
                    <span class="block">{obstacle.text}</span>
                    <Link
                        href={show(obstacle.booking)}
                        class="inline-flex min-h-6 items-center underline underline-offset-4"
                    >
                        {t('availability.open_booking', { booking: obstacle.title })}
                    </Link>
                </li>
            {/each}
        </ul>
    {/if}
    {#if mayMaintain}
        <p class="text-sm">
            <Link
                href={`${resources().url}#${anchor}`}
                class="inline-flex min-h-6 items-center underline underline-offset-4"
                aria-describedby={`${anchor}-name`}
            >
                {t('availability.open_resource')}
            </Link>
        </p>
    {/if}
</section>
