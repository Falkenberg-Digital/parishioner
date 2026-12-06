<script lang="ts">
    import { Dialog as SheetPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        asChild = false,
        children,
    }: { asChild?: boolean; children?: Snippet<[Record<string, unknown>]> } = $props();
</script>

{#if asChild}
    <SheetPrimitive.Trigger>
        {#snippet child({ props })}
            {@render children?.(props)}
        {/snippet}
    </SheetPrimitive.Trigger>
{:else}
    <SheetPrimitive.Trigger>
        {@render children?.({})}
    </SheetPrimitive.Trigger>
{/if}
