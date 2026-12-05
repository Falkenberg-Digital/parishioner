<script lang="ts">
    import type { Snippet } from 'svelte';
    import { getContext } from 'svelte';
    import { cn } from '@/lib/utils';
    import { SHEET_CONTEXT, type SheetContext } from './context';

    let {
        class: className = '',
        children,
    }: {
        class?: string;
        children?: Snippet;
    } = $props();

    const { titleId } = getContext<SheetContext>(SHEET_CONTEXT);
</script>

<h2 id={titleId} class={cn('text-lg font-semibold text-foreground', className)}>
    {@render children?.()}
</h2>
