<script lang="ts">
    import { t } from '@/lib/i18n';
    import { Link } from '@inertiajs/svelte';
    import {
        SidebarGroup,
        SidebarGroupLabel,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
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
</script>

<nav aria-label={t('nav.main')}>
    {#each groups as group (group.label ?? '')}
        <SidebarGroup class="px-2 pt-3 pb-0 first:pt-0">
            {#if group.label}
                <SidebarGroupLabel>{t(group.label)}</SidebarGroupLabel>
            {/if}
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
        </SidebarGroup>
    {/each}
</nav>
