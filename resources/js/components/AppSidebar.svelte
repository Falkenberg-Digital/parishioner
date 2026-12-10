<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import AppLogo from '@/components/AppLogo.svelte';
    import NavMain from '@/components/NavMain.svelte';
    import NavUser from '@/components/NavUser.svelte';
    import {
        Sidebar,
        SidebarContent,
        SidebarFooter,
        SidebarHeader,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
    } from '@/components/ui/sidebar';
    import { mainNavGroups as navigation } from '@/components/navigation';
    import { toUrl } from '@/lib/utils';
    import { dashboard } from '@/routes';
    import { t } from '@/lib/i18n';
    import { displayVersion } from '@/lib/version';

    let {
        children,
    }: {
        children?: Snippet;
    } = $props();

    const mainNavGroups = $derived(
        navigation(
            page.props.auth.user?.permissions ?? [],
            page.props.favourites ?? [],
            page.props.waiting ?? null,
        ),
    );

    const version = $derived(displayVersion(page.props.version));
</script>

<Sidebar collapsible="icon" variant="inset">
    <SidebarHeader>
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton
                    size="lg"
                    class="h-14"
                    asChild
                    tooltip={t('nav.home')}
                >
                    {#snippet children(props)}
                        <Link
                            {...props}
                            href={toUrl(dashboard())}
                            class={props.class}
                        >
                            <AppLogo />
                        </Link>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarHeader>

    <SidebarContent>
        <NavMain groups={mainNavGroups} />
    </SidebarContent>

    <SidebarFooter>
        <NavUser />
        <p
            class="px-2 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden"
        >
            {version === null
                ? t('nav.version_development')
                : t('nav.version', { version })}
        </p>
    </SidebarFooter>
</Sidebar>
{@render children?.()}
