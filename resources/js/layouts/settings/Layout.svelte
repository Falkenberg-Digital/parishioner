<script lang="ts">
    import { t } from '@/lib/i18n';
    import { Link } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Separator } from '@/components/ui/separator';
    import { currentUrlState } from '@/lib/currentUrl.svelte';
    import { toUrl } from '@/lib/utils';
    import { edit as editAppearance } from '@/routes/appearance';
    import { edit as editContact } from '@/routes/contact';
    import { edit as editExportProfiles } from '@/routes/export-profiles';
    import { edit as editNotices } from '@/routes/notice-settings';
    import { edit as editPersonalPage } from '@/routes/personal-page';
    import { edit as editProfile } from '@/routes/profile';
    import { edit as editSecurity } from '@/routes/security';
    import { edit as editSessions } from '@/routes/sessions';
    import { edit as editStartPage } from '@/routes/start-page';
    import { edit as editTokens } from '@/routes/tokens';
    import { edit as editWeeklyAgenda } from '@/routes/weekly-agenda';
    import type { NavItem } from '@/types';

    let {
        children,
    }: {
        children?: Snippet;
    } = $props();

    const sidebarNavItems: NavItem[] = [
        {
            title: 'settings.nav.profile',
            href: editProfile(),
        },
        {
            title: 'settings.nav.contact',
            href: editContact(),
        },
        {
            title: 'settings.nav.security',
            href: editSecurity(),
        },
        {
            title: 'settings.nav.sessions',
            href: editSessions(),
        },
        {
            title: 'settings.nav.tokens',
            href: editTokens(),
        },
        {
            title: 'settings.nav.export_profiles',
            href: editExportProfiles(),
        },
        {
            title: 'settings.nav.personal_page',
            href: editPersonalPage(),
        },
        {
            title: 'settings.nav.start_page',
            href: editStartPage(),
        },
        {
            title: 'settings.nav.weekly_agenda',
            href: editWeeklyAgenda(),
        },
        {
            title: 'settings.nav.notices',
            href: editNotices(),
        },
        {
            title: 'settings.nav.appearance',
            href: editAppearance(),
        },
    ];

    const url = currentUrlState();
</script>

<div class="px-4 py-6">
    <Heading
        title={t('settings.title')}
        description={t('settings.description')}
    />

    <div class="flex flex-col lg:flex-row lg:space-x-12">
        <aside class="w-full max-w-xl lg:w-48">
            <nav
                class="flex flex-col space-y-1 space-x-0"
                aria-label={t('settings.title')}
            >
                {#each sidebarNavItems as item (toUrl(item.href))}
                    <Button
                        variant="ghost"
                        class="w-full justify-start {url.isCurrentUrl(
                            item.href,
                            url.currentUrl,
                        )
                            ? 'bg-muted'
                            : ''}"
                        asChild
                    >
                        {#snippet children(props)}
                            <Link href={toUrl(item.href)} class={props.class}>
                                {t(item.title)}
                            </Link>
                        {/snippet}
                    </Button>
                {/each}
            </nav>
        </aside>

        <Separator class="my-6 lg:hidden" />

        <div class="flex-1 md:max-w-2xl">
            <section class="max-w-xl space-y-12">
                {@render children?.()}
            </section>
        </div>
    </div>
</div>
