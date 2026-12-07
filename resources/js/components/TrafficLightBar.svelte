<script lang="ts">
    // The bar of the signed-in account's traffic lights (FR-LST-071, ADR-0083 items 9 and 10):
    // each light leads to its list; an account without a light has no bar.
    import { Link, page } from '@inertiajs/svelte';
    import TrafficLightMarker from '@/components/lists/TrafficLightMarker.svelte';
    import { t } from '@/lib/i18n';
    import type { BarLight } from '@/lib/lights';
    import { show } from '@/routes/lists';

    const lights = $derived((page.props.trafficLights ?? []) as BarLight[]);
</script>

{#if lights.length > 0}
    <nav aria-label={t('lists.light.bar')} class="border-b border-sidebar-border/70 print:hidden" data-test="traffic-light-bar">
        <ul class="flex flex-wrap items-center gap-x-6 gap-y-1 px-4 py-2">
            {#each lights as light (light.list)}
                <li>
                    <Link
                        href={show(light.list).url}
                        class="inline-flex min-h-6 flex-wrap items-center gap-2 rounded-md text-sm hover:underline"
                        data-test="bar-light"
                    >
                        {#if light.available}
                            <span class="font-medium">{light.name}</span>
                            <TrafficLightMarker state={light} />
                        {:else}
                            <span class="text-muted-foreground" data-test="bar-light-unavailable">{t('lists.light.unavailable')}</span>
                        {/if}
                    </Link>
                </li>
            {/each}
        </ul>
    </nav>
{/if}
