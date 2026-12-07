<script lang="ts">
    // The legend of the calendar day entries a view shows (FR-CAL-009, ADR-0088 item 4): each kind in
    // its value colour with its name beside it, so that colour never stands alone.
    import { ValueMarker } from '@/components/ui/value-marker';
    import { t } from '@/lib/i18n';

    let { kinds, colours }: { kinds: string[]; colours: Record<string, number> } = $props();
</script>

{#if kinds.length > 0}
    <ul class="flex flex-wrap items-center gap-x-3 gap-y-1" aria-label={t('calendar.legend.days')} data-test="day-legend">
        {#each kinds as kind (kind)}
            <li data-test="legend-day"><ValueMarker label={t(`calendar.day.${kind}`)} token={colours[kind] ?? 0} /></li>
        {/each}
    </ul>
{/if}
