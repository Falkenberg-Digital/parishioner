<script lang="ts">
    import Check from '@lucide/svelte/icons/check';
    import { DropdownMenu as MenuPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let { value, children: text }: { value: string; children?: Snippet } = $props();
</script>

<MenuPrimitive.RadioItem
    {value}
    class="flex min-h-8 w-full cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-sm outline-none select-none hover:bg-accent hover:text-accent-foreground data-highlighted:bg-accent data-highlighted:text-accent-foreground"
>
    {#snippet children({ checked })}
        <span class="flex size-4 items-center justify-center" aria-hidden="true">
            {#if checked}<Check class="size-4" />{/if}
        </span>
        {@render text?.()}
    {/snippet}
</MenuPrimitive.RadioItem>
