<script lang="ts">
    import Breadcrumbs from '@/components/Breadcrumbs.svelte';
    import TenantIdentity from '@/components/TenantIdentity.svelte';
    import { SidebarTrigger } from '@/components/ui/sidebar';
    import type { BreadcrumbItem } from '@/types';

    let {
        breadcrumbs = [],
    }: {
        breadcrumbs?: BreadcrumbItem[];
    } = $props();
</script>

<header
    class="flex min-h-16 shrink-0 flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-sidebar-border/70 px-4 py-2 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:min-h-12"
>
    <div class="flex min-w-0 items-center gap-2">
        <SidebarTrigger class="-ml-2" />
        {#if breadcrumbs && breadcrumbs.length > 0}
            <Breadcrumbs {breadcrumbs} />
        {/if}
    </div>
    <TenantIdentity />
</header>
