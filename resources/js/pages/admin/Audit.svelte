<script module lang="ts">
    import { index } from '@/routes/admin/audit';

    export const layout = {
        breadcrumbs: [{ title: 'admin.audit.title', href: index() }],
    };
</script>

<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { auditChanges, dayOf, daySpan } from '@/lib/audit';
    import { locale, t, tc } from '@/lib/i18n';
    import { formatDateTime, formatting } from '@/lib/format';

    type AuditEntry = {
        id: number;
        occurredAt: number;
        action: string;
        actor: string | null;
        subject: string | null;
        before: Record<string, unknown> | null;
        after: Record<string, unknown> | null;
        channel: 'web' | 'console' | 'drain';
        address: string | null;
    };

    type Filters = {
        account: number | null;
        action: string | null;
        from: number | null;
        until: number | null;
    };

    let {
        records,
        total,
        page,
        perPage,
        filters,
        accounts,
        actions,
    }: {
        records: AuditEntry[];
        total: number;
        page: number;
        perPage: number;
        filters: Filters;
        accounts: { id: number; username: string }[];
        actions: string[];
    } = $props();

    let account = $state('');
    let action = $state('');
    let from = $state('');
    let until = $state('');
    // The fields show the filters the server applied, again after every visit.
    $effect.pre(() => {
        account = String(filters.account ?? '');
        action = filters.action ?? '';
        from = dayOf(filters.from, 0, formatting().timeZone);
        until = dayOf(filters.until, -1, formatting().timeZone);
    });

    const pages = $derived(Math.max(1, Math.ceil(total / perPage)));

    function query(page: number) {
        const span = daySpan(from, until, formatting().timeZone);
        const values: Record<string, string | number> = { page };

        if (account !== '') {
            values.account = account;
        }

        if (action !== '') {
            values.action = action;
        }

        if (span.from !== null) {
            values.from = span.from;
        }

        if (span.until !== null) {
            values.until = span.until;
        }

        return values;
    }

    function show(page: number) {
        router.get(index().url, query(page), { preserveState: true });
    }

    function actionLabel(key: string): string {
        const label = t(`audit.action.${key}`);

        return label === `audit.action.${key}` ? key : label;
    }
</script>

<AppHead title={t('admin.audit.title')} />

<div class="space-y-6 p-4">
    <Heading
        level={1}
        title={t('admin.audit.title')}
        description={t('admin.audit.description')}
    />

    <form
        class="flex flex-wrap items-end gap-4"
        onsubmit={(event) => {
            event.preventDefault();
            show(1);
        }}
    >
        <div class="grid gap-2">
            <Label for="audit-account">{t('admin.audit.account')}</Label>
            <select
                id="audit-account"
                bind:value={account}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
            >
                <option value="">{t('admin.audit.everyone')}</option>
                {#each accounts as option (option.id)}
                    <option value={String(option.id)}>{option.username}</option>
                {/each}
            </select>
        </div>
        <div class="grid gap-2">
            <Label for="audit-action">{t('admin.audit.action')}</Label>
            <select
                id="audit-action"
                bind:value={action}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
            >
                <option value="">{t('admin.audit.every_action')}</option>
                {#each actions as option (option)}
                    <option value={option}>{actionLabel(option)}</option>
                {/each}
            </select>
        </div>
        <div class="grid gap-2">
            <Label for="audit-from">{t('admin.audit.from')}</Label>
            <Input id="audit-from" type="date" bind:value={from} />
        </div>
        <div class="grid gap-2">
            <Label for="audit-until">{t('admin.audit.until')}</Label>
            <Input id="audit-until" type="date" bind:value={until} />
        </div>
        <Button type="submit">{t('admin.audit.filter')}</Button>
    </form>

    <p class="text-sm text-muted-foreground" aria-live="polite">
        {tc('admin.audit.count', total)}
    </p>

    {#if records.length > 0}
        <div class="overflow-x-auto rounded-lg border border-border">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50 text-muted-foreground">
                    <tr>
                        <th scope="col" class="px-4 py-2 font-medium">
                            {t('admin.audit.time')}
                        </th>
                        <th scope="col" class="px-4 py-2 font-medium">
                            {t('admin.audit.actor')}
                        </th>
                        <th scope="col" class="px-4 py-2 font-medium">
                            {t('admin.audit.action')}
                        </th>
                        <th scope="col" class="px-4 py-2 font-medium">
                            {t('admin.audit.subject')}
                        </th>
                        <th scope="col" class="px-4 py-2 font-medium">
                            {t('admin.audit.changes')}
                        </th>
                        <th scope="col" class="px-4 py-2 font-medium">
                            {t('admin.audit.source')}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each records as record (record.id)}
                        <tr data-test="audit-record" class="align-top">
                            <td class="px-4 py-2 whitespace-nowrap">
                                {formatDateTime(record.occurredAt, formatting())}
                            </td>
                            <td class="px-4 py-2">
                                {record.actor ?? t('admin.audit.nobody')}
                            </td>
                            <td class="px-4 py-2">{actionLabel(record.action)}</td>
                            <td class="px-4 py-2">{record.subject ?? ''}</td>
                            <td class="px-4 py-2">
                                <ul class="space-y-1 font-mono text-xs break-all">
                                    {#each auditChanges(record.before, record.after) as change (change.key)}
                                        <li>
                                            {t('admin.audit.change', {
                                                key: change.key,
                                                before: change.before ?? '–',
                                                after: change.after ?? '–',
                                            })}
                                        </li>
                                    {/each}
                                </ul>
                            </td>
                            <td class="px-4 py-2 text-muted-foreground">
                                {t(`admin.audit.channel.${record.channel}`)}
                                {#if record.address !== null}
                                    <span class="block">{record.address}</span>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {:else}
        <p class="text-sm">{t('admin.audit.empty')}</p>
    {/if}

    {#if pages > 1}
        <nav
            class="flex items-center gap-4"
            aria-label={t('admin.audit.pages')}
        >
            <Button
                variant="outline"
                disabled={page <= 1}
                onclick={() => show(page - 1)}
            >
                {t('admin.audit.newer')}
            </Button>
            <span class="text-sm">
                {t('admin.audit.page', {
                    page: String(page),
                    pages: String(pages),
                })}
            </span>
            <Button
                variant="outline"
                disabled={page >= pages}
                onclick={() => show(page + 1)}
            >
                {t('admin.audit.older')}
            </Button>
        </nav>
    {/if}
</div>
