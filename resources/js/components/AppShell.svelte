<script lang="ts">
    import { page } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import { SidebarProvider } from '@/components/ui/sidebar';
    import { t } from '@/lib/i18n';
    import type { AppVariant } from '@/types';

    let {
        variant = 'sidebar',
        class: className = '',
        children,
    }: {
        variant?: AppVariant;
        class?: string;
        children?: Snippet;
    } = $props();

    const isOpen = $derived(page.props.sidebarOpen);
</script>

<!-- The first focusable element of every signed-in page (ADR-0041 item 4). -->
<a
    href="#content"
    class="sr-only z-60 rounded-md bg-background px-4 py-3 text-sm font-medium focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
    data-test="skip-link">{t('shell.skip')}</a
>

{#if variant === 'header'}
    <div class="flex min-h-screen w-full flex-col {className}">
        {@render children?.()}
    </div>
{:else}
    <SidebarProvider defaultOpen={isOpen}>
        {@render children?.()}
    </SidebarProvider>
{/if}
