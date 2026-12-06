<script module lang="ts">
    import { index } from '@/routes/admin/accounts';
    import { create } from '@/routes/admin/invitations';

    export const layout = {
        breadcrumbs: [
            { title: 'admin.accounts.title', href: index() },
            { title: 'admin.invitations.create_title', href: create() },
        ],
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import InvitationsController from '@/actions/App/Adapters/Http/Administration/InvitationsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { locale, t } from '@/lib/i18n';

    let { languages }: { languages: string[] } = $props();

    // The mail is preset to the administrator's own language.
    const preset = $derived(
        languages.find((language) => locale().startsWith(language)) ??
            languages[0],
    );
</script>

<AppHead title={t('admin.invitations.create_title')} />

<div class="max-w-xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('admin.invitations.create_title')}
        description={t('admin.invitations.create_description')}
    />

    <Form {...InvitationsController.store.form()} class="space-y-6">
        {#snippet children({ errors, processing })}
            <div class="grid gap-2">
                <Label for="first_name">{t('admin.invitations.first_name')}</Label>
                <Input
                    id="first_name"
                    name="first_name"
                    required
                    maxlength={100}
                    autocomplete="off"
                />
                <InputError message={errors.first_name} />
            </div>
            <div class="grid gap-2">
                <Label for="last_name">{t('admin.invitations.last_name')}</Label>
                <Input
                    id="last_name"
                    name="last_name"
                    required
                    maxlength={100}
                    autocomplete="off"
                />
                <InputError message={errors.last_name} />
            </div>
            <div class="grid gap-2">
                <Label for="email">{t('common.email_address')}</Label>
                <Input
                    id="email"
                    name="email"
                    type="email"
                    required
                    maxlength={254}
                    autocomplete="off"
                />
                <InputError message={errors.email} />
            </div>
            <div class="grid gap-2">
                <Label for="language">{t('admin.invitations.language')}</Label>
                <select
                    id="language"
                    name="language"
                    value={preset}
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    {#each languages as language (language)}
                        <option value={language}>{t(`language.${language}`)}</option>
                    {/each}
                </select>
                <InputError message={errors.language} />
            </div>
            <Button type="submit" disabled={processing} data-test="send-invitation">
                {t('admin.invitations.submit')}
            </Button>
        {/snippet}
    </Form>
</div>
