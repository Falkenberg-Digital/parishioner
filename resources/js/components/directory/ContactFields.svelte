<script lang="ts">
    // The phone numbers and e-mail addresses of a person, as the person form and the own contact
    // page edit them (FR-DIR-001, FR-DIR-025). Any number of addresses up to the limit (ADR-0092).
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { PHONES, type ContactRow } from '@/lib/directory';
    import { t } from '@/lib/i18n';

    let {
        contact,
        limits,
        errors,
    }: {
        contact: ContactRow | null;
        limits: { phone: number; emails: number };
        errors: Record<string, string>;
    } = $props();

    let emails = $state<string[]>([]);
    $effect.pre(() => {
        emails = contact === null || contact.emails.length === 0 ? [''] : [...contact.emails];
    });
</script>

<fieldset class="grid gap-4 sm:grid-cols-2">
    <legend class="mb-2 text-base font-medium">{t('directory.contact')}</legend>
    {#each PHONES as kind (kind)}
        <div class="grid gap-1">
            <Label for={kind}>{t(`directory.phone.${kind}`)}</Label>
            <Input id={kind} name={kind} type="tel" autocomplete="off" maxlength={limits.phone} value={contact?.[kind] ?? ''} />
            <InputError message={errors[kind]} />
        </div>
    {/each}
</fieldset>

<fieldset class="space-y-2" data-test="emails">
    <legend class="mb-2 text-base font-medium">{t('directory.emails')}</legend>
    {#each emails as _, position (position)}
        <div class="flex items-center gap-2">
            <Label for={`email-${position}`} class="sr-only">{t('directory.email_number', { number: position + 1 })}</Label>
            <Input id={`email-${position}`} name="emails[]" type="email" autocomplete="off" bind:value={emails[position]} class="max-w-md" />
            {#if emails.length > 1}
                <Button type="button" variant="ghost" size="sm" onclick={() => (emails = emails.filter((__, other) => other !== position))}>
                    {t('directory.remove_email')}<span class="sr-only"> {position + 1}</span>
                </Button>
            {/if}
        </div>
    {/each}
    {#if emails.length < limits.emails}
        <Button type="button" variant="outline" size="sm" onclick={() => (emails = [...emails, ''])} data-test="add-email">{t('directory.add_email')}</Button>
    {/if}
    <InputError message={errors.emails} />
</fieldset>
