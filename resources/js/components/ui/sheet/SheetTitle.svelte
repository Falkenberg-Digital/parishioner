<script lang="ts">
    import { Dialog as SheetPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();
</script>

<SheetPrimitive.Title level={2} class={cn('text-lg font-semibold text-foreground', className)}>
    {@render children?.()}
</SheetPrimitive.Title>
