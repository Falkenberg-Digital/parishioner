<script lang="ts">
    import { Popover as PopoverPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let {
        align = 'start',
        side = 'bottom',
        sideOffset = 4,
        label = undefined,
        class: className = '',
        children,
    }: {
        align?: 'start' | 'center' | 'end';
        side?: 'top' | 'right' | 'bottom' | 'left';
        sideOffset?: number;
        /** The name of the panel, which a screen reader announces with it. */
        label?: string | undefined;
        class?: string;
        children?: Snippet;
    } = $props();
</script>

<PopoverPrimitive.Portal>
    <PopoverPrimitive.Content
        {align}
        {side}
        {sideOffset}
        aria-label={label}
        class={cn(
            'z-50 rounded-md border bg-popover p-3 text-popover-foreground shadow-md',
            className,
        )}
    >
        {@render children?.()}
    </PopoverPrimitive.Content>
</PopoverPrimitive.Portal>
