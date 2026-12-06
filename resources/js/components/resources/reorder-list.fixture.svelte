<script lang="ts">
    // Test fixture: a ReorderList of three rows for ReorderList.test.ts.
    import ReorderList from './ReorderList.svelte';

    let { onmove }: { onmove: (item: { id: number; name: string }, steps: number) => Promise<void> } = $props();
    const items = [
        { id: 1, name: 'Organist' },
        { id: 2, name: 'Altar server' },
        { id: 3, name: 'Childcare person' },
    ];
</script>

<ReorderList {items} label={(item) => item.name} {onmove}>
    {#snippet row(item)}
        <span>{item.name}</span>
    {/snippet}
</ReorderList>
