<script lang="ts">
    import { t } from '@/lib/i18n';
    import { Link, page, router } from '@inertiajs/svelte';
    import ProfileController from '@/actions/App/Adapters/Http/Settings/ProfileController';
    import {
        DropdownMenuGroup,
        DropdownMenuItem,
        DropdownMenuLabel,
        DropdownMenuRadioGroup,
        DropdownMenuRadioItem,
        DropdownMenuSeparator,
    } from '@/components/ui/dropdown-menu';
    import UserInfo from '@/components/UserInfo.svelte';
    import { toUrl } from '@/lib/utils';
    import { logout } from '@/routes';
    import { edit } from '@/routes/profile';
    import type { User } from '@/types';
    import { LogOut, Settings } from '@/components/ui/icon';

    let {
        user,
    }: {
        user: User;
    } = $props();

    const i18n = $derived(page.props.i18n);

    // The same choice as on the profile page; the next page is rendered in it (ADR-0041 item 3).
    function chooseLanguage(language: string) {
        if (language !== i18n.language) {
            router.put(toUrl(ProfileController.updateLanguage()), { language }, { preserveScroll: true });
        }
    }
</script>

<DropdownMenuLabel class="p-0 font-normal">
    <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
        <UserInfo {user} showUsername={true} />
    </div>
</DropdownMenuLabel>
<DropdownMenuSeparator />
<DropdownMenuGroup>
    <DropdownMenuItem asChild>
        {#snippet children(props)}
            <Link {...props} href={toUrl(edit())} prefetch>
                <Settings class="mr-2 h-4 w-4" />
                {t('settings.title')}
            </Link>
        {/snippet}
    </DropdownMenuItem>
</DropdownMenuGroup>
{#if i18n.languages.length > 1}
    <DropdownMenuSeparator />
    <DropdownMenuRadioGroup
        label={t('settings.profile.language')}
        value={i18n.language}
        onValueChange={chooseLanguage}
    >
        {#each i18n.languages as language (language)}
            <DropdownMenuRadioItem value={language}>
                <span lang={language}>{t(`language.${language}`)}</span>
            </DropdownMenuRadioItem>
        {/each}
    </DropdownMenuRadioGroup>
{/if}
<DropdownMenuSeparator />
<DropdownMenuItem asChild onSelect={() => router.flushAll()}>
    {#snippet children(props)}
        <Link {...props} href={logout()} as="button" data-test="logout-button">
            <LogOut class="mr-2 h-4 w-4" />
            {t('common.log_out')}
        </Link>
    {/snippet}
</DropdownMenuItem>
