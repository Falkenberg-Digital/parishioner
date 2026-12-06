<script lang="ts">
    import { DropdownMenu as MenuPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let { children }: { children?: Snippet } = $props();
</script>

<MenuPrimitive.Group>
    {@render children?.()}
</MenuPrimitive.Group>
