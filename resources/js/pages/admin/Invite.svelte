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

    type Mail = { subject: string; greeting: string; invited: string; link: string; unexpected: string };
    let {
        languages,
        preview,
    }: { languages: string[]; preview: { host: string; days: number; link: string; mails: Record<string, Mail> } } = $props();

    // The mail is preset to the administrator's own language.
    const preset = $derived(
        languages.find((language) => locale().startsWith(language)) ??
            languages[0],
    );

    // The preview is the mail the server would send, with what is typed so far.
    let firstName = $state('');
    let lastName = $state('');
    let email = $state('');
    let chosen = $state<string | null>(null);
    const language = $derived(chosen ?? preset);
    const mail = $derived(preview.mails[language]);
    const name = $derived(`${firstName.trim()} ${lastName.trim()}`.trim() || '…');
    const body = $derived(
        [mail.greeting.replace(':name', name), mail.invited, mail.link, `${preview.link}••••••••••••`, mail.unexpected].join('\n\n'),
    );
</script>

<AppHead title={t('admin.invitations.create_title')} />

<div class="max-w-5xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('admin.invitations.create_title')}
        description={t('admin.invitations.create_description')}
    />

    <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
    <Form {...InvitationsController.store.form()} class="space-y-6">
        {#snippet children({ errors, processing })}
            <div class="grid gap-2">
                <Label for="first_name">{t('admin.invitations.first_name')}</Label>
                <Input
                    id="first_name"
                    name="first_name"
                    bind:value={firstName}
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
                    bind:value={lastName}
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
                    bind:value={email}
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
                    value={language}
                    onchange={(event) => (chosen = event.currentTarget.value)}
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

    <aside class="grid gap-2 lg:sticky lg:top-4" aria-labelledby="mail-preview" data-test="mail-preview">
        <div class="flex items-baseline justify-between">
            <h2 id="mail-preview" class="text-sm font-medium">{t('admin.invitations.preview')}</h2>
            <span class="text-xs text-muted-foreground">{t('admin.invitations.preview_live')}</span>
        </div>
        <div class="overflow-hidden rounded-lg border border-border bg-card">
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 border-b border-border bg-muted/50 px-4 py-3 text-sm">
                <dt class="text-muted-foreground">{t('admin.invitations.preview_to')}</dt>
                <dd class="font-medium break-all" data-test="preview-to">{email.trim() === '' ? '…' : email.trim()}</dd>
                <dt class="text-muted-foreground">{t('admin.invitations.preview_subject')}</dt>
                <dd class="font-medium" data-test="preview-subject">{mail.subject}</dd>
            </dl>
            <pre class="px-4 py-4 font-mono text-sm leading-relaxed break-words whitespace-pre-wrap" data-test="preview-body">{body}</pre>
        </div>
        <p class="text-xs text-muted-foreground">{t('admin.invitations.preview_link_note', { days: String(preview.days) })}</p>
    </aside>
    </div>
</div>
