<script lang="ts">
    import Breadcrumbs from '@/components/Breadcrumbs.svelte';
    import SearchField from '@/components/SearchField.svelte';
    import TenantIdentity from '@/components/TenantIdentity.svelte';
    import { page } from '@inertiajs/svelte';
    import { SidebarTrigger } from '@/components/ui/sidebar';
    import type { BreadcrumbItem } from '@/types';

    let {
        breadcrumbs = [],
    }: {
        breadcrumbs?: BreadcrumbItem[];
    } = $props();
</script>

<header
    class="print:hidden sticky top-0 z-20 flex min-h-16 shrink-0 flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-sidebar-border/70 bg-background px-4 py-2 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:min-h-12"
>
    <div class="flex min-w-0 items-center gap-2">
        <SidebarTrigger class="-ml-2" />
        {#if breadcrumbs && breadcrumbs.length > 0}
            <Breadcrumbs {breadcrumbs} />
        {/if}
    </div>
    <!-- On every page, and in view while it scrolls (FR-SRC-024, ADR-0082 item 1); not before a tenant is known. -->
    {#if page.props.tenant}
        <SearchField />
    {/if}
    <TenantIdentity />
</header>
