<script lang="ts">
    import { page } from '@inertiajs/svelte';
    import { Logo } from '@/components/ui/logo';

    const name = $derived(page.props.name);
</script>

<div
    class="flex aspect-square size-10 items-center justify-center group-data-[collapsible=icon]:size-8"
>
    <Logo class="size-10 group-data-[collapsible=icon]:size-8" />
</div>
<div class="ml-1 grid flex-1 text-left text-sm">
    <span class="mb-0.5 truncate leading-tight font-semibold">{name}</span>
</div>
