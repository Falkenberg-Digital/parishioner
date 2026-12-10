<script lang="ts">
    // Test fixture: renders the main navigation with its sections, for NavMain.test.ts.
    import { SidebarProvider } from '@/components/ui/sidebar';
    import type { NavGroup } from '@/lib/navigation';
    import NavMain from './NavMain.svelte';

    let {
        groups = [],
    }: {
        groups: NavGroup[];
    } = $props();
</script>

<SidebarProvider>
    <NavMain {groups} />
</SidebarProvider>
