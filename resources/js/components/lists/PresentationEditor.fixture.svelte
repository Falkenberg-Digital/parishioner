<script lang="ts">
    // Holds the columns and the order the editor binds, and shows them, so a test can read what it edited.
    import type { OfferedColumn, ShownColumn, SortRow } from '@/lib/lists';
    import PresentationEditor from './PresentationEditor.svelte';

    let {
        offered,
        initialColumns,
        initialSort,
        colours = [],
        colour = 'default',
        limits = { columns: 3, label: 60, sorts: 2 },
        errors,
    }: {
        offered: OfferedColumn[];
        initialColumns: ShownColumn[];
        initialSort: SortRow[];
        colours?: { name: string; label: string }[];
        colour?: string;
        limits?: { columns: number; label: number; sorts: number };
        errors?: Record<string, string | undefined>;
    } = $props();

    // svelte-ignore state_referenced_locally
    let columns = $state(initialColumns.map((column) => ({ ...column })));
    // svelte-ignore state_referenced_locally
    let sort = $state(initialSort.map((level) => ({ ...level })));
</script>

<PresentationEditor {offered} bind:columns bind:sort {colours} {colour} {limits} {errors} />
<output data-test="state">{JSON.stringify({ columns, sort })}</output>
