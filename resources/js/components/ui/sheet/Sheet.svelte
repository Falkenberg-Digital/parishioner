<script lang="ts">
    // Bits UI moves focus into the sheet, keeps it there and returns it on close (ADR-0041 item 5).
    import { Dialog as SheetPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        open = $bindable(false),
        onOpenChange,
        children,
    }: { open?: boolean; onOpenChange?: (value: boolean) => void; children?: Snippet } = $props();
</script>

<SheetPrimitive.Root
    {open}
    onOpenChange={(value: boolean) => {
        open = value;
        onOpenChange?.(value);
    }}
>
    {@render children?.()}
</SheetPrimitive.Root>
