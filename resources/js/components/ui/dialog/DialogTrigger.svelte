<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        asChild = false,
        children,
    }: { asChild?: boolean; children?: Snippet<[Record<string, unknown>]> } = $props();
</script>

{#if asChild}
    <DialogPrimitive.Trigger>
        {#snippet child({ props })}
            {@render children?.(props)}
        {/snippet}
    </DialogPrimitive.Trigger>
{:else}
    <DialogPrimitive.Trigger>
        {@render children?.({})}
    </DialogPrimitive.Trigger>
{/if}
