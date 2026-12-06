<script module lang="ts">
    export const layout = {
        title: 'invitation.title',
        description: 'invitation.description',
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import InvitationController from '@/actions/App/Adapters/Http/Auth/InvitationController';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Spinner } from '@/components/ui/spinner';
    import { t } from '@/lib/i18n';

    let { token, valid }: { token: string | null; valid: boolean } = $props();
</script>

<AppHead title={t(valid ? 'invitation.title' : 'invitation.invalid_title')} />

{#if valid && token !== null}
    <Form
        {...InvitationController.accept.form(token)}
        resetOnError={['password', 'password_confirmation']}
        class="flex flex-col gap-6"
    >
        {#snippet children({ errors, processing })}
            <div class="grid gap-6">
                <div class="grid gap-2">
                    <Label for="username">{t('common.username')}</Label>
                    <Input
                        id="username"
                        name="username"
                        required
                        maxlength={64}
                        autocomplete="username"
                        autocapitalize="none"
                        spellcheck={false}
                    />
                    <InputError message={errors.username} />
                </div>
                <div class="grid gap-2">
                    <Label for="password">{t('common.password')}</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        autocomplete="new-password"
                        placeholder={t('common.password')}
                    />
                    <InputError message={errors.password} />
                </div>
                <div class="grid gap-2">
                    <Label for="password_confirmation">
                        {t('common.password_confirmation')}
                    </Label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        required
                        autocomplete="new-password"
                        placeholder={t('common.password_confirmation')}
                    />
                </div>
                <Button
                    type="submit"
                    class="mt-4 w-full"
                    disabled={processing}
                    data-test="accept-invitation"
                >
                    {#if processing}<Spinner />{/if}
                    {t('invitation.submit')}
                </Button>
            </div>
        {/snippet}
    </Form>
{:else}
    <div class="space-y-2 text-center" role="alert">
        <h2 class="text-base font-medium">{t('invitation.invalid_title')}</h2>
        <p class="text-sm text-muted-foreground">{t('invitation.invalid')}</p>
    </div>
{/if}
