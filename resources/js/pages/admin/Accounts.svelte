<script module lang="ts">
    import { index } from '@/routes/admin/accounts';

    export const layout = {
        breadcrumbs: [{ title: 'admin.accounts.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import InvitationsController from '@/actions/App/Adapters/Http/Administration/InvitationsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { locale, t } from '@/lib/i18n';
    import { formatDateTime, formatting } from '@/lib/format';
    import { index as accountsIndex, show } from '@/routes/admin/accounts';
    import { create } from '@/routes/admin/invitations';

    type Account = {
        id: number;
        username: string;
        name: string | null;
        status: 'invited' | 'active' | 'deactivated';
        twoFactor: boolean;
        permissions: string[];
    };

    type Invitation = {
        id: number;
        name: string | null;
        language: string;
        state: 'open' | 'expired' | 'withdrawn' | 'accepted';
        createdAt: number;
        expiresAt: number;
        sentAt: number | null;
    };

    let {
        accounts,
        invitations,
        query,
    }: { accounts: Account[]; invitations: Invitation[]; query: string } =
        $props();

    // The field starts with the search that produced the list and then belongs to the user.
    let search = $state(untrack(() => query));

    function find(event: SubmitEvent): void {
        event.preventDefault();
        const q = search.trim();
        router.visit(accountsIndex(q === '' ? {} : { query: { q } }), {
            preserveState: true,
        });
    }

    const tones = {
        invited: 'info',
        active: 'success',
        deactivated: 'neutral',
    } as const;

    const invitationTones = {
        open: 'info',
        expired: 'warning',
        withdrawn: 'neutral',
        accepted: 'success',
    } as const;

    function visit(action: { url: string; method: 'post' | 'delete' }): void {
        router.visit(action, { preserveScroll: true });
    }
</script>

<AppHead title={t('admin.accounts.title')} />

<div class="space-y-6 p-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <Heading
            level={1}
            title={t('admin.accounts.title')}
            description={t('admin.accounts.description')}
        />
        <Button onclick={() => router.visit(create())} data-test="invite">
            {t('admin.accounts.invite')}
        </Button>
    </div>

    <form
        role="search"
        class="flex flex-wrap items-end gap-2"
        onsubmit={find}
        data-test="account-search"
    >
        <div class="grid gap-1">
            <label for="account-search" class="text-sm font-medium">
                {t('admin.accounts.search')}
            </label>
            <Input
                id="account-search"
                name="q"
                type="search"
                class="w-72 max-w-full"
                bind:value={search}
            />
        </div>
        <Button type="submit" variant="secondary">
            {t('admin.accounts.search_submit')}
        </Button>
    </form>

    {#if accounts.length === 0 && query !== ''}
        <p class="text-sm text-muted-foreground" role="status">
            {t('admin.accounts.no_match', { query })}
        </p>
    {/if}

    <div class="overflow-x-auto rounded-lg border border-border">
        <table class="w-full text-left text-sm">
            <thead class="bg-muted/50 text-muted-foreground">
                <tr>
                    <th scope="col" class="px-4 py-2 font-medium">
                        {t('admin.accounts.name')}
                    </th>
                    <th scope="col" class="px-4 py-2 font-medium">
                        {t('common.username')}
                    </th>
                    <th scope="col" class="px-4 py-2 font-medium">
                        {t('admin.accounts.status')}
                    </th>
                    <th scope="col" class="px-4 py-2 font-medium">
                        {t('admin.accounts.permissions')}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                {#each accounts as account (account.id)}
                    <tr data-test="account">
                        <td class="px-4 py-2">
                            <Link
                                href={show(account.id)}
                                class="inline-flex min-h-6 items-center font-medium underline-offset-4 hover:underline"
                            >
                                {account.name ?? account.username}
                            </Link>
                        </td>
                        <td class="px-4 py-2">{account.username}</td>
                        <td class="px-4 py-2">
                            <StatusBadge
                                label={t(`admin.accounts.status.${account.status}`)}
                                tone={tones[account.status]}
                            />
                        </td>
                        <td class="px-4 py-2 text-muted-foreground">
                            {account.permissions.length === 0
                                ? t('admin.accounts.no_permissions')
                                : account.permissions
                                      .map((key) => t(`permission.${key}`))
                                      .join(', ')}
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>

    {#if invitations.length > 0}
        <section class="space-y-4" aria-labelledby="invitations-heading">
            <div class="space-y-1">
                <h2 id="invitations-heading" class="text-base font-medium">
                    {t('admin.invitations.title')}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {t('admin.invitations.description')}
                </p>
            </div>
            <div class="overflow-x-auto rounded-lg border border-border">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-4 py-2 font-medium">
                                {t('admin.accounts.name')}
                            </th>
                            <th scope="col" class="px-4 py-2 font-medium">
                                {t('admin.accounts.status')}
                            </th>
                            <th scope="col" class="px-4 py-2 font-medium">
                                {t('admin.invitations.mailed')}
                            </th>
                            <th scope="col" class="px-4 py-2 font-medium">
                                {t('admin.invitations.expires')}
                            </th>
                            <th scope="col" class="px-4 py-2 font-medium">
                                <span class="sr-only">{t('admin.audit.action')}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        {#each invitations as invitation (invitation.id)}
                            <tr data-test="invitation">
                                <td class="px-4 py-2">{invitation.name ?? ''}</td>
                                <td class="px-4 py-2">
                                    <StatusBadge
                                        label={t(
                                            `admin.invitations.state.${invitation.state}`,
                                        )}
                                        tone={invitationTones[invitation.state]}
                                    />
                                </td>
                                <td class="px-4 py-2 text-muted-foreground">
                                    {invitation.sentAt === null
                                        ? t('admin.invitations.not_mailed')
                                        : formatDateTime(invitation.sentAt, formatting())}
                                </td>
                                <td class="px-4 py-2 text-muted-foreground">
                                    {formatDateTime(invitation.expiresAt, formatting())}
                                </td>
                                <td class="px-4 py-2">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        {#if invitation.state === 'open'}
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onclick={() =>
                                                    visit(
                                                        InvitationsController.withdraw(
                                                            invitation.id,
                                                        ),
                                                    )}
                                                data-test="withdraw"
                                            >
                                                {t('admin.invitations.withdraw')}
                                            </Button>
                                        {/if}
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onclick={() =>
                                                visit(
                                                    InvitationsController.sendAgain(
                                                        invitation.id,
                                                    ),
                                                )}
                                            data-test="send-again"
                                        >
                                            {t('admin.invitations.send_again')}
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        </section>
    {/if}
</div>
