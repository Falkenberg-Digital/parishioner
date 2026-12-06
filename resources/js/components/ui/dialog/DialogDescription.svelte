<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();
</script>

<DialogPrimitive.Description class={cn('text-sm text-muted-foreground', className)}>
    {@render children?.()}
</DialogPrimitive.Description>
