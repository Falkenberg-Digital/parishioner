<script lang="ts">
    // The legend of the year view (FR-CAL-019): each colour and mark in use, named as text. A day
    // kind or an absence type that is switched off is not listed, and the legend is printed with the
    // view.
    import { ValueMarker } from '@/components/ui/value-marker';
    import { t } from '@/lib/i18n';
    import type { Colour } from '@/lib/results';

    let {
        heat,
        threshold,
        days,
        dayColours,
        absenceTypes,
        colours,
    }: {
        heat: boolean;
        threshold: number;
        days: string[];
        dayColours: Record<string, number>;
        absenceTypes: string[];
        colours: Colour[];
    } = $props();
</script>

<section aria-labelledby="calendar-legend-heading" class="flex flex-wrap items-center gap-x-3 gap-y-1" data-test="calendar-legend">
    <h2 id="calendar-legend-heading" class="sr-only print:not-sr-only print:text-sm print:font-medium">{t('calendar.year.legend')}</h2>
    <ul class="flex flex-wrap items-center gap-x-3 gap-y-1">
        {#if heat}
            <li class="flex items-center gap-1.5" data-test="legend-heat">
                <span aria-hidden="true" class="size-4 rounded-sm border border-border bg-background"></span>{t('calendar.year.heat.empty')}
            </li>
            <li class="flex items-center gap-1.5">
                <span aria-hidden="true" class="size-4 rounded-sm border border-border bg-primary/10"></span>{t('calendar.year.heat.normal', { threshold })}
            </li>
            <li class="flex items-center gap-1.5">
                <span aria-hidden="true" class="size-4 rounded-sm border-2 border-foreground bg-primary/30"></span>{t('calendar.year.heat.high', { threshold })}
            </li>
        {:else}
            <li class="flex items-center gap-1.5" data-test="legend-weekend">
                <span aria-hidden="true" class="size-4 rounded-sm border border-dashed border-border bg-muted"></span>{t('calendar.year.legend.weekend')}
            </li>
        {/if}
        {#each days as kind (kind)}
            <li data-test="legend-day"><ValueMarker label={t(`calendar.day.${kind}`)} token={dayColours[kind] ?? 0} /></li>
        {/each}
        {#each absenceTypes as type (type)}
            <li data-test="legend-absence">{t('calendar.year.absent', { types: type })}</li>
        {/each}
        {#each colours as entry (entry.token + entry.label)}
            <li data-test="legend-colour"><ValueMarker label={entry.label} token={entry.token} /></li>
        {/each}
    </ul>
</section>
