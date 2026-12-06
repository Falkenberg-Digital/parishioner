<script lang="ts">
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();
</script>

<div class={cn('mb-4 flex flex-col gap-1.5', className)}>
    {@render children?.()}
</div>
