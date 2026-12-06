<script module lang="ts">
    import { edit } from '@/routes/security';

    export const layout = {
        breadcrumbs: [
            {
                title: 'settings.security.title',
                href: edit(),
            },
        ],
    };
</script>

<script lang="ts">
    import { t } from '@/lib/i18n';
    import {
        Form ,
        page,
    } from '@inertiajs/svelte';
    import SecurityController from '@/actions/App/Adapters/Http/Settings/SecurityController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
    import { Button } from '@/components/ui/button';
    import { Label } from '@/components/ui/label';
    import ManageTwoFactor from '@/components/ManageTwoFactor.svelte';
    const canManageTwoFactor = $derived(Boolean(page.props.canManageTwoFactor));
    const requiresConfirmation = $derived(
        Boolean(page.props.requiresConfirmation),
    );
    const twoFactorEnabled = $derived(Boolean(page.props.twoFactorEnabled));

    let {
        passwordRules,
        mustChangePassword = false,
        twoFactorRequired = false,
    }: {
        passwordRules: string;
        mustChangePassword?: boolean;
        twoFactorRequired?: boolean;
    } = $props();
</script>

<AppHead title={t('settings.security.title')} />

<h1 class="sr-only">{t('settings.security.title')}</h1>

<div class="space-y-6">
    {#if mustChangePassword || twoFactorRequired}
        <Alert>
            <AlertTitle>{t('settings.security.setup_title')}</AlertTitle>
            <AlertDescription>
                {#if mustChangePassword}
                    <p>{t('settings.security.must_change_password')}</p>
                {/if}
                {#if twoFactorRequired}
                    <p>{t('settings.security.two_factor_required')}</p>
                {/if}
            </AlertDescription>
        </Alert>
    {/if}

    <Heading
        variant="small"
        title={t('settings.security.password_heading')}
        description={t('settings.security.password_description')}
    />

    <Form
        {...SecurityController.update.form()}
        class="space-y-6"
        options={{ preserveScroll: true }}
        resetOnSuccess
        resetOnError={['password', 'password_confirmation', 'current_password']}
    >
        {#snippet children({ errors, processing })}
            <div class="grid gap-2">
                <Label for="current_password">{t('settings.security.current_password')}</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    class="mt-1 block w-full"
                    autocomplete="current-password"
                    placeholder={t('settings.security.current_password')}
                />
                <InputError message={errors.current_password} />
            </div>

            <div class="grid gap-2">
                <Label for="password">{t('settings.security.new_password')}</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    placeholder={t('settings.security.new_password')}
                    passwordrules={passwordRules}
                />
                <InputError message={errors.password} />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">{t('common.password_confirmation')}</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    placeholder={t('common.password_confirmation')}
                    passwordrules={passwordRules}
                />
                <InputError message={errors.password_confirmation} />
            </div>

            <div class="flex items-center gap-4">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="update-password-button"
                >
                    {t('common.save')}
                </Button>
            </div>
        {/snippet}
    </Form>
</div>

<ManageTwoFactor
    {canManageTwoFactor}
    {requiresConfirmation}
    {twoFactorEnabled}
/>

