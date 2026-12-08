<script module lang="ts">
    import { edit } from '@/routes/contact';

    export const layout = {
        breadcrumbs: [{ title: 'settings.contact.title', href: edit() }],
    };
</script>

<script lang="ts">
    // A person keeps their own phone numbers and e-mail addresses (FR-DIR-025).
    import { Form } from '@inertiajs/svelte';
    import ContactController from '@/actions/App/Adapters/Http/Settings/ContactController';
    import AppHead from '@/components/AppHead.svelte';
    import ContactFields from '@/components/directory/ContactFields.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import type { ContactRow } from '@/lib/directory';
    import { t } from '@/lib/i18n';

    let { contact, limits }: { contact: ContactRow | null; limits: { phone: number; emails: number } } = $props();
</script>

<AppHead title={t('settings.contact.title')} />

<h1 class="sr-only">{t('settings.contact.title')}</h1>

<div class="flex flex-col space-y-6">
    <Heading variant="small" title={t('settings.contact.title')} description={t('settings.contact.description')} />

    <Form {...ContactController.update.form()} class="space-y-6" options={{ preserveScroll: true }}>
        {#snippet children({ errors, processing })}
            <ContactFields {contact} {limits} {errors} />
            <Button type="submit" disabled={processing} data-test="save-contact">{t('common.save')}</Button>
        {/snippet}
    </Form>
</div>
