<script lang="ts">
    import { t } from '@/lib/i18n';
    import { Link } from '@inertiajs/svelte';
    import { ChevronRight } from '@/components/ui/icon';
    import {
        SidebarGroup,
        SidebarGroupLabel,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
        useSidebar,
    } from '@/components/ui/sidebar';
    import { currentUrlState } from '@/lib/currentUrl.svelte';
    import { toUrl } from '@/lib/utils';
    import type { NavGroup } from '@/lib/navigation';

    let {
        groups = [],
    }: {
        groups: NavGroup[];
    } = $props();

    const url = currentUrlState();

    const { state: sidebarState, isMobile: sidebarIsMobile } = useSidebar();

    /** The sections the account folded away, remembered between visits (NFR-A11Y-006). */
    const STORAGE_KEY = 'nav-closed-sections';

    let closed = $state<string[]>(readClosed());

    function readClosed(): string[] {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            const parsed = raw ? JSON.parse(raw) : [];

            return Array.isArray(parsed)
                ? parsed.filter((entry): entry is string => typeof entry === 'string')
                : [];
        } catch {
            // A blocked or full storage must not break the menu.
            return [];
        }
    }

    function writeClosed(): void {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(closed));
        } catch {
            // A blocked or full storage must not break the menu.
        }
    }

    function menuId(group: NavGroup, index: number): string {
        const name = (group.label ?? '').replace(/[^a-zA-Z0-9]+/g, '-');

        return `nav-menu-${name || 'group'}-${index}`;
    }

    /** The section holding the page in view stays open, whatever was stored. */
    function holdsCurrentPage(group: NavGroup): boolean {
        return group.items.some((item) =>
            url.isCurrentUrl(item.href, url.currentUrl),
        );
    }

    /**
     * A section holding the page in view stays open, whatever was stored.
     */
    function isOpen(group: NavGroup): boolean {
        if (holdsCurrentPage(group)) {
            return true;
        }

        return !closed.includes(group.label ?? '');
    }

    function toggle(group: NavGroup): void {
        const label = group.label ?? '';

        // The section of the page in view always stays open; it cannot be folded away.
        if (label === '' || holdsCurrentPage(group)) {
            return;
        }

        closed = closed.includes(label)
            ? closed.filter((entry) => entry !== label)
            : [...closed, label];

        writeClosed();
    }
</script>

{#snippet menu(group: NavGroup)}
    <SidebarMenu>
        {#each group.items as item (toUrl(item.href))}
            <SidebarMenuItem>
                <SidebarMenuButton
                    asChild
                    isActive={url.isCurrentUrl(item.href, url.currentUrl)}
                    tooltip={item.literal ? item.title : t(item.title)}
                >
                    {#snippet children(props)}
                        <Link
                            {...props}
                            href={toUrl(item.href)}
                            class={props.class}
                        >
                            {#if item.icon}
                                <item.icon class="size-4 shrink-0" />
                            {/if}
                            <span>{item.literal ? item.title : t(item.title)}</span>
                            {#if item.count}
                                <span class="ms-auto text-xs font-medium tabular-nums" data-test="nav-count">{t('nav.count', { count: String(item.count) })}</span>
                            {/if}
                        </Link>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        {/each}
    </SidebarMenu>
{/snippet}

<nav aria-label={t('nav.main')}>
    {#each groups as group, index (group.label ?? `group-${index}`)}
        <SidebarGroup class="px-2 pt-3 pb-0 first:pt-0">
            {#if group.label}
                {#if $sidebarState === 'collapsed' && !$sidebarIsMobile}
                    <!-- Folded to icons there is no section to fold: every entry stays visible. -->
                    <SidebarGroupLabel>{t(group.label)}</SidebarGroupLabel>
                    {@render menu(group)}
                {:else}
                    {@const open = isOpen(group)}
                    <SidebarGroupLabel>
                        <button
                            type="button"
                            class="flex h-full w-full items-center justify-between gap-1 text-left text-xs font-medium uppercase tracking-wider text-sidebar-foreground/60 transition-colors hover:text-sidebar-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                            aria-expanded={open}
                            aria-controls={menuId(group, index)}
                            data-test="nav-section"
                            onclick={() => toggle(group)}
                        >
                            <span class="truncate">{t(group.label)}</span>
                            <ChevronRight
                                class={open
                                    ? 'size-4 shrink-0 rotate-90 transition-transform'
                                    : 'size-4 shrink-0 transition-transform'}
                                aria-hidden="true"
                            />
                        </button>
                    </SidebarGroupLabel>
                    <div id={menuId(group, index)} hidden={!open}>
                        {@render menu(group)}
                    </div>
                {/if}
            {:else}
                {@render menu(group)}
            {/if}
        </SidebarGroup>
    {/each}
</nav>
