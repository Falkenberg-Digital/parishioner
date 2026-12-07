<script lang="ts">
    // The definition of a list in words, read-only (ADR-0079 items 9 and 10): its booking kinds and
    // its rows in order, the rows of a priority group together in a numbered frame.
    import { t } from '@/lib/i18n';
    import { rowSummary, segments } from '@/lib/search';
    import type { Choice, SearchCriterion, SearchRow } from '@/lib/search';

    let {
        criteria,
        choices,
        kinds,
        rows,
        problems = [],
    }: {
        criteria: SearchCriterion[];
        choices: Record<string, Choice[]>;
        kinds: string[];
        rows: SearchRow[];
        /** What no longer holds, by row; a problem without a row concerns the whole definition. */
        problems?: { row: number | null; message: string }[];
    } = $props();

    const blocks = $derived(segments(rows));
</script>

{#snippet line(position: number)}
    {@const row = rows[position]}
    <li class="text-sm" data-test="definition-row">
        {#if position > 0}
            <span class="text-muted-foreground">{t(`search.linkage.${row.l}`)}</span>
        {/if}
        {rowSummary(row, criteria, choices, t)}
        {#each problems.filter((problem) => problem.row === position) as problem (problem.message)}
            <span class="block text-destructive" data-test="definition-problem">{problem.message}</span>
        {/each}
    </li>
{/snippet}

<div class="space-y-3" data-test="definition">
    <p class="text-sm">
        <span class="font-medium">{t('search.kinds')}:</span>
        {kinds.map((kind) => t(`bookings.kind.${kind}`)).join(', ')}
    </p>
    {#each problems.filter((problem) => problem.row === null) as problem (problem.message)}
        <p class="text-sm text-destructive" data-test="definition-problem">{problem.message}</p>
    {/each}
    {#if rows.length === 0}
        <p class="text-sm text-muted-foreground">{t('lists.definition.no_rows')}</p>
    {:else}
        <ol class="space-y-2">
            {#each blocks as block (block.from)}
                {#if block.group === null}
                    {@render line(block.from)}
                {:else}
                    <li class="rounded-lg border-2 border-border p-3" data-test="priority-group">
                        <p class="text-sm font-medium">{t('lists.priority.label', { number: block.group })}</p>
                        <ol class="mt-2 space-y-2">
                            {#each { length: block.to - block.from } as _, offset (offset)}
                                {@render line(block.from + offset)}
                            {/each}
                        </ol>
                    </li>
                {/if}
            {/each}
        </ol>
    {/if}
</div>
