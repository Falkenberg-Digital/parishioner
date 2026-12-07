<script module lang="ts">
    import { index } from '@/routes/admin/personal-pages';

    export const layout = {
        breadcrumbs: [{ title: 'nav.personal_pages', href: index() }],
    };
</script>

<script lang="ts">
    // The personal pages of the tenant (FR-LST-076, FR-LST-078, FR-LST-080, ADR-0084 items 2 to 6):
    // the addresses in use, read-only; an address is issued in one dialog, the lifetime set in another.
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
    import { destroy, lifetime, store } from '@/routes/admin/personal-pages';

    type Address = {
        person: number;
        name: string | null;
        issuer: string | null;
        issuedAt: number;
        expiresAt: number;
        lastUsedAt: number | null;
        works: boolean;
    };

    let {
        addresses,
        people,
        issued,
        days,
        maxDays,
    }: {
        addresses: Address[];
        people: { id: number; name: string }[];
        issued: { url: string; expiresAt: number; name: string | null } | null;
        days: number;
        maxDays: number;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    let adding = $state(false);
    let person = $state<number | null>(null);
    let setting = $state(false);
    let chosenDays = $state(0);
    let errors = $state<Record<string, string>>({});

    function begin() {
        errors = {};
        person = null;
        adding = true;
    }

    function issue() {
        router.post(
            store().url,
            { person },
            { preserveScroll: true, onSuccess: () => (adding = false), onError: (refused) => (errors = refused) },
        );
    }

    function keepDays() {
        router.put(
            lifetime().url,
            { days: chosenDays },
            { preserveScroll: true, onSuccess: () => (setting = false), onError: (refused) => (errors = refused) },
        );
    }
</script>

<AppHead title={t('nav.personal_pages')} />

<div class="max-w-5xl space-y-6 p-4">
    <Heading level={1} title={t('nav.personal_pages')} description={t('personal.admin.description')} />

    {#if issued !== null}
        <IssuedAddress title={t('personal.issued.for', { name: issued.name ?? '' })} {issued} />
    {/if}

    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm" data-test="lifetime-state">{t('personal.admin.lifetime.state', { days })}</p>
        <div class="flex flex-wrap gap-2">
            <Button
                type="button"
                variant="outline"
                onclick={() => {
                    errors = {};
                    chosenDays = days;
                    setting = true;
                }}
                data-test="change-lifetime"
            >
                {t('personal.admin.lifetime.change')}
            </Button>
            <Button type="button" onclick={begin} data-test="add-address">{t('personal.admin.add')}</Button>
        </div>
    </div>

    {#if addresses.length === 0}
        <p class="text-sm text-muted-foreground" data-test="no-addresses">{t('personal.admin.none')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border border-border px-3">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{t('nav.personal_pages')}</caption>
                <thead class="border-b border-border">
                    <tr>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.person')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('personal.admin.issuer')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('personal.admin.issued')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('personal.admin.expires')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('personal.admin.last_used')}</th>
                        <th scope="col" class="py-2 font-medium"><span class="sr-only">{t('settings.tokens.revoke')}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each addresses as address (address.person)}
                        <tr data-test="address">
                            <th scope="row" class="py-2 pr-4 align-top font-medium">
                                {address.name ?? ''}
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
                                    aria-label={t('personal.admin.revoke_for', { name: address.name ?? '' })}
                                    onclick={() => router.delete(destroy(address.person).url, { preserveScroll: true })}
                                    data-test="revoke-address"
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
        <DialogTitle>{t('personal.admin.add')}</DialogTitle>
        <DialogDescription>{t('personal.admin.add.description', { days })}</DialogDescription>
        <form
            class="space-y-4"
            onsubmit={(event) => {
                event.preventDefault();
                issue();
            }}
        >
            <label class="grid gap-1 text-sm">
                <span>{t('bookings.field.person')}</span>
                <select class={field} bind:value={person} required data-test="address-person">
                    <option value={null}></option>
                    {#each people as entry (entry.id)}
                        <option value={entry.id}>{entry.name}</option>
                    {/each}
                </select>
            </label>
            <InputError message={errors.person} />
            <DialogFooter>
                <Button type="button" variant="outline" onclick={() => (adding = false)}>{t('common.cancel')}</Button>
                <Button type="submit" data-test="issue-address">{t('personal.admin.add')}</Button>
            </DialogFooter>
        </form>
    </DialogContent>
</Dialog>

<Dialog open={setting} onOpenChange={(value: boolean) => (setting = value)}>
    <DialogContent class="max-w-md">
        <DialogTitle>{t('personal.admin.lifetime.title')}</DialogTitle>
        <DialogDescription>{t('personal.admin.lifetime.description', { max: maxDays })}</DialogDescription>
        <form
            class="space-y-4"
            onsubmit={(event) => {
                event.preventDefault();
                keepDays();
            }}
        >
            <label class="grid gap-1 text-sm">
                <span>{t('personal.admin.lifetime.days')}</span>
                <input type="number" class="{field} w-32" min="1" max={maxDays} step="1" required bind:value={chosenDays} data-test="lifetime-days" />
            </label>
            <InputError message={errors.days} />
            <DialogFooter>
                <Button type="button" variant="outline" onclick={() => (setting = false)}>{t('common.cancel')}</Button>
                <Button type="submit" data-test="save-lifetime">{t('common.save')}</Button>
            </DialogFooter>
        </form>
    </DialogContent>
</Dialog>
