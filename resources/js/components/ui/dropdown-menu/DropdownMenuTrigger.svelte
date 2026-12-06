<script lang="ts">
    import { DropdownMenu as MenuPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        asChild = false,
        children,
    }: { asChild?: boolean; children?: Snippet<[Record<string, unknown>]> } = $props();
</script>

{#if asChild}
    <MenuPrimitive.Trigger>
        {#snippet child({ props })}
            {@render children?.(props)}
        {/snippet}
    </MenuPrimitive.Trigger>
{:else}
    <MenuPrimitive.Trigger>
        {@render children?.({})}
    </MenuPrimitive.Trigger>
{/if}
