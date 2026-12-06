<script lang="ts">
    // Bits UI moves focus into the dialog, keeps it there and returns it on close (ADR-0041 item 5).
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        open = $bindable(false),
        onOpenChange,
        children,
    }: { open?: boolean; onOpenChange?: (value: boolean) => void; children?: Snippet } = $props();
</script>

<DialogPrimitive.Root
    {open}
    onOpenChange={(value: boolean) => {
        open = value;
        onOpenChange?.(value);
    }}
>
    {@render children?.()}
</DialogPrimitive.Root>
