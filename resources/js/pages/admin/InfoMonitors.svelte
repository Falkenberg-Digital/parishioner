<script module lang="ts">
    import { index } from '@/routes/admin/info-monitors';

    export const layout = {
        breadcrumbs: [{ title: 'nav.info_monitors', href: index() }],
    };
</script>

<script lang="ts">
    // The info monitors of the tenant (FR-PUB-059, FR-LST-065, ADR-0101 items 1 to 3): the addresses in
    // use with their lists, read-only; an address is issued for a saved list in one dialog and shown once.
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import IssuedAddress from '@/components/IssuedAddress.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { destroy, store } from '@/routes/admin/info-monitors';

    type Address = {
        list: number;
        name: string | null;
        issuer: string | null;
        issuedAt: number;
        expiresAt: number;
        lastUsedAt: number | null;
        works: boolean;
    };

    let {
        addresses,
        lists,
        issued,
    }: {
        addresses: Address[];
        lists: { id: number; name: string }[];
        issued: { url: string; expiresAt: number; name: string | null } | null;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    let adding = $state(false);
    let list = $state<number | null>(null);
    let errors = $state<Record<string, string>>({});

    function begin() {
        errors = {};
        list = null;
        adding = true;
    }

    function issue() {
        router.post(
            store().url,
            { list },
            { preserveScroll: true, onSuccess: () => (adding = false), onError: (refused) => (errors = refused) },
        );
    }
</script>

<AppHead title={t('nav.info_monitors')} />

<div class="max-w-5xl space-y-6 p-4">
    <Heading level={1} title={t('nav.info_monitors')} description={t('monitor.admin.description')} />

    {#if issued !== null}
        <IssuedAddress title={t('monitor.issued.for', { name: issued.name ?? '' })} {issued} />
    {/if}

    <div class="flex justify-end">
        <Button type="button" onclick={begin} data-test="add-monitor">{t('monitor.admin.add')}</Button>
    </div>

    {#if addresses.length === 0}
        <p class="text-sm text-muted-foreground" data-test="no-monitors">{t('monitor.admin.none')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border border-border px-3">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{t('nav.info_monitors')}</caption>
                <thead class="border-b border-border">
                    <tr>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('monitor.admin.list')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('personal.admin.issuer')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('personal.admin.issued')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('personal.admin.expires')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('personal.admin.last_used')}</th>
                        <th scope="col" class="py-2 font-medium"><span class="sr-only">{t('settings.tokens.revoke')}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each addresses as address (address.list)}
                        <tr data-test="monitor-address">
                            <th scope="row" class="py-2 pr-4 align-top font-medium">
                                {address.name ?? t('monitor.admin.list_gone')}
                                {#if !address.works}
                                    <div class="mt-1"><StatusBadge label={t('personal.admin.stopped')} tone="warning" /></div>
                                {/if}
                            </th>
                            <td class="py-2 pr-4 align-top">{address.issuer ?? ''}</td>
                            <td class="py-2 pr-4 align-top whitespace-nowrap">{formatDateTime(address.issuedAt, formatting())}</td>
                            <td class="py-2 pr-4 align-top whitespace-nowrap">{formatDateTime(address.expiresAt, formatting())}</td>
                            <td class="py-2 pr-4 align-top whitespace-nowrap">
                                {address.lastUsedAt === null ? t('personal.admin.never') : formatDateTime(address.lastUsedAt, formatting())}
                            </td>
                            <td class="py-2 align-top">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    aria-label={t('monitor.admin.revoke_for', { name: address.name ?? '' })}
                                    onclick={() => router.delete(destroy(address.list).url, { preserveScroll: true })}
                                    data-test="revoke-monitor"
                                >
                                    {t('settings.tokens.revoke')}
                                </Button>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>

<Dialog open={adding} onOpenChange={(value: boolean) => (adding = value)}>
    <DialogContent class="max-w-md">
        <DialogTitle>{t('monitor.admin.add')}</DialogTitle>
        <DialogDescription>{t('monitor.admin.add.description')}</DialogDescription>
        <form
            class="space-y-4"
            onsubmit={(event) => {
                event.preventDefault();
                issue();
            }}
        >
            <label class="grid gap-1 text-sm">
                <span>{t('monitor.admin.list')}</span>
                <select class={field} bind:value={list} required data-test="monitor-list">
                    <option value={null}></option>
                    {#each lists as entry (entry.id)}
                        <option value={entry.id}>{entry.name}</option>
                    {/each}
                </select>
            </label>
            <InputError message={errors.list} />
            <DialogFooter>
                <Button type="button" variant="outline" onclick={() => (adding = false)}>{t('common.cancel')}</Button>
                <Button type="submit" data-test="issue-monitor">{t('monitor.admin.add')}</Button>
            </DialogFooter>
        </form>
    </DialogContent>
</Dialog>
