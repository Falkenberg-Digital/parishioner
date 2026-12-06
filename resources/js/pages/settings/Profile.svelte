<script module lang="ts">
    import { edit } from '@/routes/profile';

    export const layout = {
        breadcrumbs: [
            {
                title: 'settings.profile.title',
                href: edit(),
            },
        ],
    };
</script>

<script lang="ts">
    import { t } from '@/lib/i18n';
    import { Form } from '@inertiajs/svelte';
    import ProfileController from '@/actions/App/Adapters/Http/Settings/ProfileController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';

    let {
        username,
        name,
        language,
        languages,
        timeZone,
    }: {
        username: string;
        name: string | null;
        language: string | null;
        languages: string[];
        timeZone: string;
    } = $props();
</script>

<AppHead title={t('settings.profile.title')} />

<h1 class="sr-only">{t('settings.profile.title')}</h1>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title={t('settings.profile.heading')}
        description={t('settings.profile.description')}
    />

    <Form
        {...ProfileController.update.form()}
        class="space-y-6"
        options={{ preserveScroll: true }}
    >
        {#snippet children({ errors, processing })}
            {#if name}
                <div class="grid gap-2">
                    <Label for="name">{t('settings.profile.name')}</Label>
                    <Input
                        id="name"
                        class="mt-1 block w-full"
                        value={name}
                        readonly
                    />
                </div>
            {/if}

            <div class="grid gap-2">
                <Label for="username">{t('common.username')}</Label>
                <Input
                    id="username"
                    name="username"
                    class="mt-1 block w-full"
                    value={username}
                    required
                    autocomplete="username"
                />
                <InputError class="mt-2" message={errors.username} />
            </div>

            <div class="flex items-center gap-4">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="update-profile-button">{t('common.save')}</Button
                >
            </div>
        {/snippet}
    </Form>

    <Heading
        variant="small"
        title={t('settings.profile.language_heading')}
        description={t('settings.profile.language_description')}
    />

    <Form
        {...ProfileController.updateLanguage.form()}
        class="space-y-6"
        options={{ preserveScroll: true }}
    >
        {#snippet children({ errors, processing })}
            <div class="grid gap-2">
                <Label for="language">{t('settings.profile.language')}</Label>
                <select
                    id="language"
                    name="language"
                    value={language ?? ''}
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">{t('settings.profile.language_browser')}</option>
                    {#each languages as choice (choice)}
                        <option value={choice}>{t(`language.${choice}`)}</option>
                    {/each}
                </select>
                <InputError class="mt-2" message={errors.language} />
            </div>

            <div class="grid gap-2">
                <Label for="time_zone">{t('settings.profile.time_zone')}</Label>
                <Input id="time_zone" value={timeZone} readonly />
                <p class="text-sm text-muted-foreground">
                    {t('settings.profile.time_zone_hint')}
                </p>
            </div>

            <div class="flex items-center gap-4">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="update-language-button">{t('common.save')}</Button
                >
            </div>
        {/snippet}
    </Form>
</div>
