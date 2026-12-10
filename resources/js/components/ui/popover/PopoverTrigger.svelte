<script lang="ts">
    import { Popover as PopoverPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        asChild = false,
        children,
    }: { asChild?: boolean; children?: Snippet<[Record<string, unknown>]> } = $props();
</script>

{#if asChild}
    <PopoverPrimitive.Trigger>
        {#snippet child({ props })}
            {@render children?.(props)}
        {/snippet}
    </PopoverPrimitive.Trigger>
{:else}
    <PopoverPrimitive.Trigger>
        {@render children?.({})}
    </PopoverPrimitive.Trigger>
{/if}
