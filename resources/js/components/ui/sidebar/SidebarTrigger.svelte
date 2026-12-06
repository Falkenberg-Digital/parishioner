<script lang="ts">
    import { t } from '@/lib/i18n';
    import { getContext } from 'svelte';
    import { PanelLeftClose, PanelLeftOpen } from '@lucide/svelte';
    import { Button } from '@/components/ui/button';
    import { cn } from '@/lib/utils';
    import { SIDEBAR_CONTEXT, type SidebarContext } from './context';

    // Opens the main menu: at least 44 by 44 CSS pixels (NFR-A11Y-011, ADR-0041 item 6).
    let { class: className = '' } = $props();

    const { isMobile, state, toggleSidebar } = getContext<SidebarContext>(SIDEBAR_CONTEXT);
</script>

<Button
    data-sidebar="trigger"
    data-slot="sidebar-trigger"
    variant="ghost"
    size="icon"
    class={cn('size-11', className)}
    onclick={toggleSidebar}
>
    {#if $isMobile || $state === 'collapsed'}
        <PanelLeftOpen class="size-4" />
    {:else}
        <PanelLeftClose class="size-4" />
    {/if}
    <span class="sr-only">{t('ui.toggle_sidebar')}</span>
</Button>
