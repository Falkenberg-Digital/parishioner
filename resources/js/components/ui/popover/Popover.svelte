<script lang="ts">
    // A panel that opens beside the control that opens it; bits-ui gives it its place, its roles
    // and the focus back to the trigger.
    import { Popover as PopoverPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let { open = $bindable(false), children }: { open?: boolean; children?: Snippet } = $props();
</script>

<PopoverPrimitive.Root bind:open>
    {@render children?.()}
</PopoverPrimitive.Root>
