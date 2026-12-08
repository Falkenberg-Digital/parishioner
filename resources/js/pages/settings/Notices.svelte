<script module lang="ts">
    import { edit } from '@/routes/notice-settings';

    export const layout = {
        breadcrumbs: [{ title: 'settings.nav.notices', href: edit() }],
    };
</script>

<script lang="ts">
    // How the account receives its change notices (FR-USR-013 to FR-USR-015, FR-NTF-011, ADR-0096
    // item 6): in the inbox, by the daily digest, and at an alternative address. The page says so
    // when the digest is on and has no address to go to.
    import { Form } from '@inertiajs/svelte';
    import NoticeSettingsController from '@/actions/App/Adapters/Http/Settings/NoticeSettingsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n';

    let {
        inApp,
        digest,
        alternativeEmail,
        emailLength,
        noAddress,
    }: {
        inApp: boolean;
        digest: boolean;
        alternativeEmail: string | null;
        emailLength: number;
        noAddress: boolean;
    } = $props();
</script>

<AppHead title={t('settings.nav.notices')} />

<h1 class="sr-only">{t('settings.nav.notices')}</h1>

<div class="space-y-6">
    <Heading variant="small" title={t('settings.nav.notices')} description={t('notices.settings.description')} />

    {#if noAddress}
        <p class="rounded-md border border-border p-3 text-sm" role="status" data-test="no-digest-address">{t('notices.settings.no_address')}</p>
    {/if}

    <Form {...NoticeSettingsController.update.form()} class="space-y-4" options={{ preserveScroll: true }}>
        {#snippet children({ errors, processing })}
            <label class="flex min-h-9 items-center gap-2 text-sm">
                <input type="checkbox" name="in_app" value="1" checked={inApp} class="size-4 accent-primary" data-test="notices-in-app" />
                {t('notices.settings.in_app')}
            </label>
            <label class="flex min-h-9 items-center gap-2 text-sm">
                <input type="checkbox" name="digest" value="1" checked={digest} class="size-4 accent-primary" data-test="notices-digest" />
                {t('notices.settings.digest')}
            </label>
            <div class="grid max-w-sm gap-2">
                <Label for="alternative_email">{t('notices.settings.alternative_email')}</Label>
                <Input
                    id="alternative_email"
                    name="alternative_email"
                    type="email"
                    maxlength={emailLength}
                    value={alternativeEmail ?? ''}
                    autocomplete="email"
                    aria-describedby="alternative_email_hint"
                />
                <p id="alternative_email_hint" class="text-sm text-muted-foreground">{t('notices.settings.alternative_email_hint')}</p>
                <InputError message={errors.alternative_email} />
            </div>
            <Button type="submit" disabled={processing} data-test="save-notices">{t('common.save')}</Button>
        {/snippet}
    </Form>
</div>
