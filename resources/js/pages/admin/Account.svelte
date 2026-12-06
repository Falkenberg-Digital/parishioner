<script module lang="ts">
    import { index } from '@/routes/admin/accounts';

    export const layout = {
        breadcrumbs: [{ title: 'admin.accounts.title', href: index() }],
    };
</script>

<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import AccountsController from '@/actions/App/Adapters/Http/Administration/AccountsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import {
        chooseRegion,
        editable,
        offered,
        payload,
        toggleParish,
        type ParishChoice,
        type ServerGrant,
    } from '@/lib/grants';
    import { t, tc } from '@/lib/i18n';

    type Account = {
        id: number;
        username: string;
        name: string | null;
        status: 'invited' | 'active' | 'deactivated';
        twoFactor: boolean;
        self: boolean;
        activeTokens: number;
        /** Present only when the viewer may see contact data (ADR-0044). */
        email?: string | null;
    };

    let {
        account,
        permissions,
        parishes,
        regions,
    }: {
        account: Account;
        permissions: ServerGrant[];
        parishes: ParishChoice[];
        regions: { id: number; name: string }[];
    } = $props();

    // A region is offered while it has an active parish to choose.
    const choosable = $derived(
        regions.filter((region) =>
            parishes.some(
                (parish) => parish.region === region.id && parish.active,
            ),
        ),
    );

    let grants = $state(editable([]));
    $effect.pre(() => {
        grants = editable(permissions);
    });
    let saving = $state(false);
    const errors = $derived(page.props.errors ?? {});

    function save(): void {
        router.put(
            AccountsController.updatePermissions(account.id),
            { grants: payload(grants) },
            {
                preserveScroll: true,
                onStart: () => (saving = true),
                onFinish: () => (saving = false),
            },
        );
    }

    function post(action: { url: string; method: 'post' | 'delete' }): void {
        router.visit(action, { preserveScroll: true });
    }
</script>

<AppHead title={account.name ?? account.username} />

<div class="max-w-3xl space-y-8 p-4">
    <div class="space-y-2">
        <Heading
            level={1}
            title={account.name ?? account.username}
            description={t('admin.accounts.signs_in_as', {
                username: account.username,
            })}
        />
        <div class="flex flex-wrap gap-2">
            <StatusBadge
                label={t(`admin.accounts.status.${account.status}`)}
                tone={account.status === 'active' ? 'success' : 'neutral'}
            />
            <StatusBadge
                label={account.twoFactor
                    ? t('admin.accounts.two_factor_on')
                    : t('admin.accounts.two_factor_off')}
                tone={account.twoFactor ? 'success' : 'warning'}
            />
        </div>
        {#if account.email !== undefined}
            <dl class="text-sm" data-test="contact">
                <dt class="sr-only">{t('common.email_address')}</dt>
                <dd>{account.email ?? t('admin.accounts.no_email')}</dd>
            </dl>
        {/if}
    </div>

    <section class="space-y-4" aria-labelledby="permissions-heading">
        <h2 id="permissions-heading" class="text-base font-medium">
            {t('admin.accounts.permissions')}
        </h2>
        <p class="text-sm text-muted-foreground">
            {t('admin.accounts.permissions_help')}
        </p>

        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each grants as grant (grant.key)}
                <li class="space-y-3 p-4" data-test="grant">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <Label for={`scope-${grant.key}`}>
                            {t(`permission.${grant.key}`)}
                        </Label>
                        <select
                            id={`scope-${grant.key}`}
                            bind:value={grant.scope}
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option value="none">
                                {t('admin.accounts.scope.none')}
                            </option>
                            <option value="all">
                                {t('admin.accounts.scope.all')}
                            </option>
                            <option
                                value="parishes"
                                disabled={!parishes.some((parish) => parish.active)}
                            >
                                {t('admin.accounts.scope.parishes')}
                            </option>
                        </select>
                    </div>
                    {#if grant.scope === 'parishes'}
                        {#if choosable.length > 0}
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm text-muted-foreground">
                                    {t('admin.accounts.choose_region')}
                                </span>
                                {#each choosable as region (region.id)}
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onclick={() =>
                                            chooseRegion(grant, parishes, region.id)}
                                    >
                                        {region.name}
                                    </Button>
                                {/each}
                            </div>
                        {/if}
                        <fieldset class="flex flex-wrap gap-4">
                            <legend class="sr-only">
                                {t('admin.accounts.parishes_for', {
                                    permission: t(`permission.${grant.key}`),
                                })}
                            </legend>
                            {#each offered(parishes, grant) as parish (parish.id)}
                                <Label
                                    for={`parish-${grant.key}-${parish.id}`}
                                    class="flex items-center gap-2"
                                >
                                    <Checkbox
                                        id={`parish-${grant.key}-${parish.id}`}
                                        bind:checked={
                                            () => grant.parishes.includes(parish.id),
                                            (on: boolean) =>
                                                toggleParish(grant, parish.id, on)
                                        }
                                    />
                                    <span>
                                        {parish.active
                                            ? parish.name
                                            : t('admin.parishes.deactivated_name', {
                                                  name: parish.name,
                                              })}
                                    </span>
                                </Label>
                            {/each}
                        </fieldset>
                    {/if}
                </li>
            {/each}
        </ul>
        <InputError message={errors.grants} />

        <Button onclick={save} disabled={saving} data-test="save-permissions">
            {t('common.save')}
        </Button>
    </section>

    <section class="space-y-4" aria-labelledby="access-heading">
        <h2 id="access-heading" class="text-base font-medium">
            {t('admin.accounts.access')}
        </h2>
        <InputError message={errors.status ?? errors.password} />
        {#if account.status === 'deactivated'}
            <p class="text-sm text-muted-foreground">
                {t('admin.accounts.delete_description')}
            </p>
        {/if}
        <div class="flex flex-wrap gap-3">
            {#if !account.self}
                <Button
                    variant="outline"
                    onclick={() =>
                        post(AccountsController.resetPassword(account.id))}
                    data-test="reset-password"
                >
                    {t('admin.accounts.reset_password')}
                </Button>
            {/if}
            <Button
                variant="outline"
                onclick={() => post(AccountsController.endSessions(account.id))}
            >
                {t('admin.accounts.end_sessions')}
            </Button>
            {#if account.activeTokens > 0}
                <Button
                    variant="outline"
                    onclick={() =>
                        post(AccountsController.revokeTokens(account.id))}
                    data-test="revoke-tokens"
                >
                    {tc('admin.accounts.revoke_tokens', account.activeTokens)}
                </Button>
            {/if}
            {#if account.status === 'deactivated'}
                <Button
                    variant="outline"
                    onclick={() =>
                        post(AccountsController.reactivate(account.id))}
                >
                    {t('admin.accounts.reactivate')}
                </Button>
                <Button
                    variant="destructive"
                    onclick={() => post(AccountsController.destroy(account.id))}
                    data-test="delete-account"
                >
                    {t('admin.accounts.delete')}
                </Button>
            {:else if !account.self}
                <Button
                    variant="destructive"
                    onclick={() =>
                        post(AccountsController.deactivate(account.id))}
                    data-test="deactivate"
                >
                    {t('admin.accounts.deactivate')}
                </Button>
            {/if}
        </div>
    </section>
</div>
