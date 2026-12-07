<script lang="ts">
    // One traffic light as it is read (ADR-0083 item 7): the label of the condition that applies
    // with the hit count beside it, and the colour only as a marker of the label.
    import { StatusBadge } from '@/components/ui/status-badge';
    import { t } from '@/lib/i18n';
    import { lightReason, lightTone } from '@/lib/lights';
    import type { LightState } from '@/lib/lights';

    let { state }: { state: LightState } = $props();

    const tone = $derived(lightTone(state.colour));
</script>

<span class="inline-flex flex-wrap items-center gap-1.5 text-sm" data-test="traffic-light" data-colour={state.colour}>
    {#if tone === null}
        <span class="font-medium">{state.label}</span>
    {:else}
        <StatusBadge label={state.label} {tone} />
    {/if}
    <span class="whitespace-nowrap text-muted-foreground" data-test="light-count">{t('lists.light.count', { count: state.count })}</span>
    <span class="sr-only">({lightReason(state)})</span>
</span>
