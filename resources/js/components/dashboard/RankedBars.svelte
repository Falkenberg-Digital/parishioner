<script lang="ts">
    // Named amounts as bars on one baseline, each with its amount beside it (ADR-0108).
    type Row = { name: string; value: number; note?: string };

    let { rows }: { rows: Row[] } = $props();

    const highest = $derived(Math.max(1, ...rows.map((row) => row.value)));
</script>

<ul class="space-y-3" data-test="ranked-bars">
    {#each rows as row, index (index)}
        <li class="space-y-1 text-sm">
            <p class="flex justify-between gap-4">
                <span>{row.name}</span>
                <span class="whitespace-nowrap">
                    <span class="font-medium tabular-nums">{row.value}</span>
                    {#if row.note}
                        <span class="text-muted-foreground">({row.note})</span>
                    {/if}
                </span>
            </p>
            <div class="h-2 rounded-sm bg-muted" aria-hidden="true">
                <div
                    class="h-2 rounded-r-sm bg-chart-1"
                    style:width="{(row.value / highest) * 100}%"
                ></div>
            </div>
        </li>
    {/each}
</ul>
