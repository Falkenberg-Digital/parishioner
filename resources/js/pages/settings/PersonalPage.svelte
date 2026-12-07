<script module lang="ts">
    import { edit } from '@/routes/personal-page';

    export const layout = {
        breadcrumbs: [{ title: 'settings.nav.personal_page', href: edit() }],
    };
</script>

<script lang="ts">
    // The address of the user's own personal page (FR-USR-024, FR-USR-026, ADR-0084 items 2 to 5).
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import IssuedAddress from '@/components/IssuedAddress.svelte';
    import { Button } from '@/components/ui/button';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { destroy, store } from '@/routes/personal-page';

    let {
        address,
        issued,
        days,
    }: {
        address: { issuedAt: number; expiresAt: number; works: boolean } | null;
        issued: { url: string; expiresAt: number } | null;
        days: number;
    } = $props();
</script>

<AppHead title={t('settings.nav.personal_page')} />

<h1 class="sr-only">{t('settings.nav.personal_page')}</h1>

<div class="space-y-6">
    <Heading variant="small" title={t('settings.nav.personal_page')} description={t('personal.own.description')} />

    {#if issued !== null}
        <IssuedAddress title={t('personal.issued')} {issued} />
    {/if}

    <p class="text-sm" data-test="personal-address-state">
        {#if address === null}
            {t('personal.own.none')}
        {:else if !address.works}
            {t('personal.own.stopped')}
        {:else}
            {t('personal.own.state', {
                issued: formatDateTime(address.issuedAt, formatting()),
                expires: formatDateTime(address.expiresAt, formatting()),
            })}
        {/if}
    </p>

    <div class="flex flex-wrap gap-2">
        <Button type="button" onclick={() => router.post(store().url, {}, { preserveScroll: true })} data-test="issue-address">
            {address === null ? t('personal.own.create') : t('personal.own.replace')}
        </Button>
        {#if address !== null}
            <Button type="button" variant="destructive" onclick={() => router.delete(destroy().url, { preserveScroll: true })} data-test="revoke-address">
                {t('personal.own.revoke')}
            </Button>
        {/if}
    </div>
    <p class="text-sm text-muted-foreground">{t('personal.own.hint', { days })}</p>
</div>
