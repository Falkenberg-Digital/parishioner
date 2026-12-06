<script lang="ts">
    import { Dialog as SheetPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();
</script>

<SheetPrimitive.Description class={cn('text-sm text-muted-foreground', className)}>
    {@render children?.()}
</SheetPrimitive.Description>
