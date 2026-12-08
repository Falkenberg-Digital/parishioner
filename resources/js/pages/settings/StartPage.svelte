<script module lang="ts">
    import { edit } from '@/routes/start-page';

    export const layout = {
        breadcrumbs: [{ title: 'settings.nav.start_page', href: edit() }],
    };
</script>

<script lang="ts">
    // The start page (FR-USR-016, ADR-0097 item 5): the view the account lands on after sign-in and
    // from the logo. The default follows the view the tenant configured.
    import { Form } from '@inertiajs/svelte';
    import StartPageController from '@/actions/App/Adapters/Http/Settings/StartPageController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';

    let {
        choice,
        choices,
        tenantDefault,
    }: {
        choice: string;
        choices: string[];
        tenantDefault: string;
    } = $props();
</script>

<AppHead title={t('settings.nav.start_page')} />

<h1 class="sr-only">{t('settings.nav.start_page')}</h1>

<div class="space-y-6">
    <Heading variant="small" title={t('settings.nav.start_page')} description={t('start_page.description')} />

    <Form {...StartPageController.update.form()} class="space-y-4" options={{ preserveScroll: true }}>
        {#snippet children({ errors, processing })}
            <fieldset class="space-y-2 text-sm">
                <legend class="sr-only">{t('settings.nav.start_page')}</legend>
                {#each choices as offered (offered)}
                    <label class="flex min-h-9 items-center gap-2">
                        <input type="radio" name="start_page" value={offered} checked={offered === choice} class="size-4 accent-primary" data-test={`start-page-${offered}`} />
                        {offered === 'default'
                            ? t('start_page.default_named', { view: t(`start_page.choice.${tenantDefault}`) })
                            : t(`start_page.choice.${offered}`)}
                    </label>
                {/each}
            </fieldset>
            <InputError message={errors.start_page} />
            <Button type="submit" disabled={processing} data-test="save-start-page">{t('common.save')}</Button>
        {/snippet}
    </Form>
</div>
