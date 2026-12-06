<script module lang="ts">
    export const layout = {
        title: 'signin.title',
        description: 'signin.description',
    };
</script>

<script lang="ts">
    import { t } from '@/lib/i18n';
    import { Form } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Spinner } from '@/components/ui/spinner';
    import { store } from '@/routes/login';

    let {
        status = '',
    }: {
        status?: string;
    } = $props();
</script>

<AppHead title={t('signin.page_title')} />

{#if status}
    <div class="mb-4 text-center text-sm font-medium text-foreground">
        {status}
    </div>
{/if}

<Form
    {...store.form()}
    resetOnSuccess={['password']}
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
                    autocomplete="current-password"
                    placeholder={t('common.password')}
                />
                <InputError message={errors.password} />
            </div>

            <div class="flex items-center justify-between">
                <Label for="remember" class="flex items-center space-x-3">
                    <Checkbox id="remember" name="remember" />
                    <span>{t('signin.remember')}</span>
                </Label>
            </div>

            <Button
                type="submit"
                class="mt-4 w-full"
                disabled={processing}
                data-test="login-button"
            >
                {#if processing}<Spinner />{/if}
                {t('signin.submit')}
            </Button>
        </div>

    {/snippet}
</Form>
