<script lang="ts">
    import { DropdownMenu as MenuPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let {
        align = 'start',
        side = 'bottom',
        sideOffset = 4,
        class: className = '',
        children,
    }: {
        align?: 'start' | 'center' | 'end';
        side?: 'top' | 'right' | 'bottom' | 'left';
        sideOffset?: number;
        class?: string;
        children?: Snippet;
    } = $props();
</script>

<MenuPrimitive.Portal>
    <MenuPrimitive.Content
        {align}
        {side}
        {sideOffset}
        class={cn(
            'z-50 max-h-(--bits-dropdown-menu-content-available-height) min-w-48 overflow-y-auto rounded-md border bg-popover p-2 text-popover-foreground shadow-md',
            className,
        )}
    >
        {@render children?.()}
    </MenuPrimitive.Content>
</MenuPrimitive.Portal>
