<script module lang="ts">
    import { index as lists } from '@/routes/lists';

    export const layout = {
        breadcrumbs: [{ title: 'nav.lists', href: lists() }],
    };
</script>

<script lang="ts">
    // Calendar feeds of one saved list (FR-LST-037, FR-LST-061, INT-CAL-003, INT-CAL-012, ADR-0102
    // item 3): the account's own feeds of the list with their format, a new one in the format of a
    // profile, its address shown once, and its end.
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/lists';
    import { destroy, store } from '@/routes/lists/feeds';
    import { edit as profilesPage } from '@/routes/export-profiles';

    type Feed = { id: number; format: string; createdAt: number; expiresAt: number; lastUsedAt: number | null; uses: number; state: 'active' | 'expired' | 'revoked' };

    let {
        list,
        feeds,
        profiles,
        formats,
        defaultFormat,
        issued,
    }: {
        list: { id: number; name: string };
        feeds: Feed[];
        profiles: { id: number; name: string; format: string; isDefault: boolean }[];
        formats: string[];
        defaultFormat: string;
        issued: { url: string; expiresAt: number } | null;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const tones = { active: 'success', expired: 'warning', revoked: 'neutral' } as const;

    // svelte-ignore state_referenced_locally
    let format = $state(defaultFormat);
    let errors = $state<Record<string, string>>({});

    function subscribe() {
        router.post(store(list.id).url, { format }, { preserveScroll: true, onError: (refused) => (errors = refused) });
    }
</script>

<AppHead title={t('feeds.title', { name: list.name })} />

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} title={t('feeds.title', { name: list.name })} description={t('feeds.description')} />

    <p class="text-sm">
        <Link href={show(list.id)} class="underline underline-offset-4" data-test="back-to-list">{t('feeds.back')}</Link>
    </p>

    {#if issued !== null}
        <div class="space-y-2 rounded-lg border border-border p-4 text-sm" role="status" data-test="issued-feed">
            <p class="font-medium">{t('feeds.new_address')}</p>
            <code class="block rounded bg-muted p-2 font-mono break-all" data-test="issued-url">{issued.url}</code>
            <p class="text-muted-foreground">{t('feeds.issued_once', { expires: formatDateTime(issued.expiresAt, formatting()) })}</p>
        </div>
    {/if}

    <form
        class="flex flex-wrap items-end gap-3 rounded-lg border border-border p-4"
        onsubmit={(event) => {
            event.preventDefault();
            subscribe();
        }}
    >
        <label class="grid gap-1 text-sm">
            <span>{t('feeds.format')}</span>
            <select class={field} bind:value={format} data-test="feed-format">
                {#each profiles as profile (profile.id)}
                    <option value={profile.format}>{t('feeds.profile_option', { name: profile.name, format: t(`feeds.format.${profile.format}`) })}</option>
                {/each}
                {#each formats as offered (offered)}
                    <option value={offered}>{t(`feeds.format.${offered}`)}</option>
                {/each}
            </select>
        </label>
        <Button type="submit" data-test="subscribe">{t('feeds.subscribe')}</Button>
        <InputError message={errors.format} />
        <p class="w-full text-sm text-muted-foreground">
            <Link href={profilesPage()} class="underline underline-offset-4">{t('feeds.profiles_link')}</Link>
        </p>
    </form>

    {#if feeds.length === 0}
        <p class="text-sm text-muted-foreground" data-test="no-feeds">{t('feeds.none')}</p>
    {:else}
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each feeds as feed (feed.id)}
                <li class="flex flex-wrap items-center justify-between gap-4 p-4" data-test="feed">
                    <div class="space-y-1 text-sm">
                        <p class="flex flex-wrap items-center gap-2 font-medium">
                            {t(`feeds.format.${feed.format}`)}
                            <StatusBadge label={t(`settings.tokens.state.${feed.state}`)} tone={tones[feed.state]} />
                        </p>
                        <p class="text-muted-foreground">
                            {t('settings.tokens.dates', { created: formatDateTime(feed.createdAt, formatting()), expires: formatDateTime(feed.expiresAt, formatting()) })}
                        </p>
                        <p class="text-muted-foreground">
                            {feed.lastUsedAt === null ? t('settings.tokens.never_used') : t('settings.tokens.last_used', { last: formatDateTime(feed.lastUsedAt, formatting()) })}
                        </p>
                        <p class="text-muted-foreground">{t('settings.tokens.uses', { count: feed.uses })}</p>
                    </div>
                    <Button
                        variant="destructive"
                        size="sm"
                        onclick={() => router.delete(destroy({ list: list.id, accessToken: feed.id }).url, { preserveScroll: true })}
                        data-test="end-feed"
                    >
                        {t('feeds.end')}
                    </Button>
                </li>
            {/each}
        </ul>
    {/if}
</div>
