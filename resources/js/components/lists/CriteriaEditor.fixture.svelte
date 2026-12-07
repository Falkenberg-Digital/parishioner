<script lang="ts">
    // Holds the kinds and rows the editor binds, and shows them, so a test can read what it edited.
    import type { Choice, SearchCriterion, SearchRow } from '@/lib/search';
    import CriteriaEditor from './CriteriaEditor.svelte';

    let {
        criteria,
        choices = {},
        initialKinds,
        initialRows,
        linkages,
        errors,
    }: {
        criteria: SearchCriterion[];
        choices?: Record<string, Choice[]>;
        initialKinds: string[];
        initialRows: SearchRow[];
        linkages?: string[];
        errors?: Record<string, string | undefined>;
    } = $props();

    // svelte-ignore state_referenced_locally
    let kinds = $state([...initialKinds]);
    // svelte-ignore state_referenced_locally
    let rows = $state(initialRows.map((row) => ({ ...row, v: [...row.v] })));
</script>

<CriteriaEditor {criteria} sections={['texts', 'time_and_kind']} common={['title', 'start']} {choices} bind:kinds bind:rows {linkages} {errors} />
<output data-test="state">{JSON.stringify({ kinds, rows })}</output>
