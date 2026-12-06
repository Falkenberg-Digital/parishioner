<script module lang="ts">
    import { index } from '@/routes/admin/accounts';

    export const layout = {
        breadcrumbs: [{ title: 'admin.accounts.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/admin/accounts';

    type Account = {
        id: number;
        username: string;
        name: string | null;
        status: 'invited' | 'active' | 'deactivated';
        twoFactor: boolean;
        permissions: string[];
    };

    let { accounts }: { accounts: Account[] } = $props();

    const tones = {
        invited: 'info',
        active: 'success',
        deactivated: 'neutral',
    } as const;
</script>

<AppHead title={t('admin.accounts.title')} />

<div class="space-y-6 p-4">
    <Heading
        title={t('admin.accounts.title')}
        description={t('admin.accounts.description')}
    />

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
                                class="font-medium underline-offset-4 hover:underline"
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
</div>
