<script lang="ts">
    import type { Snippet } from 'svelte';

    let { children }: { children?: Snippet } = $props();
</script>

<div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
    {@render children?.()}
</div>
