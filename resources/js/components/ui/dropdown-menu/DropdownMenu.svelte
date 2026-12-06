<script lang="ts">
    // Bits UI gives the menu its roles, arrow keys, typeahead and focus return (ADR-0041 item 5).
    import { DropdownMenu as MenuPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let { open = $bindable(false), children }: { open?: boolean; children?: Snippet } = $props();
</script>

<MenuPrimitive.Root bind:open>
    {@render children?.()}
</MenuPrimitive.Root>
