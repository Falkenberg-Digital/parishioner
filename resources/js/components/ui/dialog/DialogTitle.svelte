<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();
</script>

<DialogPrimitive.Title level={2} class={cn('pr-8 text-lg leading-none font-semibold tracking-tight', className)}>
    {@render children?.()}
</DialogPrimitive.Title>
