<script lang="ts">
    import type { Snippet } from 'svelte';
    import { setContext } from 'svelte';
    import { DIALOG_CONTEXT, type DialogContext } from './context';

    let {
        open = $bindable(false),
        onOpenChange,
        children,
    }: { open?: boolean; onOpenChange?: (value: boolean) => void; children?: Snippet } = $props();

    const uid = $props.id();

    const context: DialogContext = {
        titleId: `dialog-title-${uid}`,
        open: () => open,
        setOpen: (value: boolean) => {
            open = value;
            onOpenChange?.(value);
        },
    };

    setContext(DIALOG_CONTEXT, context);
</script>

{@render children?.()}
