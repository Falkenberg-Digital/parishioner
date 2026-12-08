<script module lang="ts">
    import { index } from '@/routes/admin/catalogs';

    export const layout = {
        breadcrumbs: [{ title: 'catalogs.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, page, router } from '@inertiajs/svelte';
    import CatalogsController from '@/actions/App/Adapters/Http/Administration/CatalogsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import ReorderList from '@/components/resources/ReorderList.svelte';
    import TranslationFields from '@/components/translations/TranslationFields.svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { SegmentedControl } from '@/components/ui/segmented-control';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { t } from '@/lib/i18n';
    import { visible as shown, wholeListSteps } from '@/lib/ordering';
    import type { Translations } from '@/lib/translations';

    type Entry = {
        id: number;
        name: string;
        original: string;
        translations: Translations;
        default: boolean;
        active: boolean;
        carries: string | null;
    };

    let {
        roles,
        services,
        blockReasons,
        rentalStatuses,
        advertisingChannels,
        carries,
        limits,
        locales,
    }: {
        roles: Entry[];
        services: Entry[];
        blockReasons: Entry[];
        rentalStatuses: Entry[];
        advertisingChannels: Entry[];
        carries: string[];
        limits: { name: number };
        locales: string[];
    } = $props();

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    type Kind = 'roles' | 'services' | 'block-reasons' | 'rental-statuses' | 'advertising-channels';

    const kinds = {
        roles: {
            row: 'role',
            add: 'catalogs.add_role',
            store: CatalogsController.storeRole,
            update: CatalogsController.updateRole,
            activate: CatalogsController.activateRole,
            move: CatalogsController.moveRole,
        },
        services: {
            row: 'service',
            add: 'catalogs.add_service',
            store: CatalogsController.storeService,
            update: CatalogsController.updateService,
            activate: CatalogsController.activateService,
            move: CatalogsController.moveService,
        },
        'block-reasons': {
            row: 'block-reasons',
            add: 'catalogs.add_block_reason',
            store: CatalogsController.storeBlockReason,
            update: CatalogsController.updateBlockReason,
            activate: CatalogsController.activateBlockReason,
            move: CatalogsController.moveBlockReason,
        },
        'rental-statuses': {
            row: 'rental-statuses',
            add: 'catalogs.add_rental_status',
            store: CatalogsController.storeRentalStatus,
            update: CatalogsController.updateRentalStatus,
            activate: CatalogsController.activateRentalStatus,
            move: CatalogsController.moveRentalStatus,
        },
        'advertising-channels': {
            row: 'advertising-channels',
            add: 'catalogs.add_advertising_channel',
            store: CatalogsController.storeAdvertisingChannel,
            update: CatalogsController.updateAdvertisingChannel,
            activate: CatalogsController.activateAdvertisingChannel,
            move: CatalogsController.moveAdvertisingChannel,
        },
    };

    // One entry at a time: the dialog edits `entry`, or adds a new one of `kind` when `entry` is null.
    let editing = $state<{ kind: Kind; entry: Entry | null } | null>(null);
    const config = $derived(editing ? kinds[editing.kind] : null);

    // One catalog at a time (ADR-0066).
    let tab = $state<Kind>('roles');
    const lists = $derived({
        roles,
        services,
        'block-reasons': blockReasons,
        'rental-statuses': rentalStatuses,
        'advertising-channels': advertisingChannels,
    });
    const headings: Record<Kind, string> = {
        roles: 'catalogs.roles',
        services: 'catalogs.services',
        'block-reasons': 'catalogs.block_reasons',
        'rental-statuses': 'catalogs.rental_statuses',
        'advertising-channels': 'catalogs.advertising_channels',
    };
    const tabs = $derived((Object.keys(headings) as Kind[]).map((kind) => ({ value: kind, label: t(headings[kind]) })));

    // Deactivated entries are hidden unless asked for, and always come last (ADR-0066).
    let showOff = $state(false);
    const deactivated = $derived(lists[tab].filter((entry) => !entry.active).length);
    const visible = (entries: Entry[]): Entry[] => shown(entries, showOff);

    // The server moves an entry one place per request, so a drag over several places is several requests.
    // `steps` counts places in the list as shown; the server counts places in the whole list.
    async function moveEntry(kind: Kind, entries: Entry[], entry: Entry, steps: number): Promise<void> {
        const global = wholeListSteps(entries, entry, steps, showOff);
        await moveBy(kind, entry, global);
    }

    async function moveBy(kind: Kind, entry: Entry, steps: number): Promise<void> {
        const move = kinds[kind].move.form(entry.id);
        for (let done = 0; done < Math.abs(steps); done++) {
            await new Promise<void>((resolve) =>
                router.post(move.action, { step: Math.sign(steps) }, { preserveScroll: true, onFinish: () => resolve() }),
            );
        }
    }

    function setActive(kind: Kind, entry: Entry): void {
        router.post(
            kinds[kind].activate.form(entry.id).action,
            { active: entry.active ? '0' : '1' },
            { preserveScroll: true, onSuccess: () => (editing = null) },
        );
    }
</script>

<AppHead title={t('catalogs.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading level={1} title={t('catalogs.title')} description={t('catalogs.description')} />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <SegmentedControl
            label={t('catalogs.title')}
            options={tabs}
            bind:value={() => tab, (value) => (tab = value as Kind)}
        />
        {#if deactivated > 0 || showOff}
            <label class="flex items-center gap-2 text-sm">
                {t('resources.show_deactivated', { count: String(deactivated) })}
                <Switch bind:checked={showOff} data-test="show-deactivated" />
            </label>
        {/if}
    </div>

    <section class="space-y-3" aria-labelledby="catalog-heading">
        <h2 id="catalog-heading" class="sr-only">{t(headings[tab])}</h2>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-muted-foreground">
                {#if tab === 'services'}{t('catalogs.defaults_hint')}{/if}
            </p>
            <Button type="button" data-test={`add-${kinds[tab].row}`} onclick={() => (editing = { kind: tab, entry: null })}>
                {t(kinds[tab].add)}
            </Button>
        </div>
        <ReorderList
            items={visible(lists[tab])}
            label={(entry) => entry.name}
            onmove={(entry, steps) => moveEntry(tab, lists[tab], entry, steps)}
            test={kinds[tab].row}
        >
            {#snippet row(entry)}
                <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="font-medium">{entry.name}</span>
                        {#if entry.carries}
                            <span class="text-sm text-muted-foreground">
                                {t('catalogs.carries')}: {t(`catalogs.carries.${entry.carries}`)}
                            </span>
                        {/if}
                        {#if !entry.active}
                            <StatusBadge label={t('catalogs.deactivated')} tone="neutral" />
                        {/if}
                    </div>
                    <Button type="button" variant="outline" size="sm" onclick={() => (editing = { kind: tab, entry })}>
                        {t('common.edit')}<span class="sr-only"> {entry.name}</span>
                    </Button>
                </div>
            {/snippet}
        </ReorderList>
    </section>
    <InputError message={(page.props.errors as Record<string, string> | undefined)?.active} />
</div>

<Dialog open={editing !== null} onOpenChange={(value: boolean) => !value && (editing = null)}>
    <DialogContent class="max-w-xl">
        {#if editing && config}
            {@const entry = editing.entry}
            {@const kind = editing.kind}
            <DialogTitle>{entry ? entry.name : t(config.add)}</DialogTitle>
            <Form
                {...entry ? config.update.form(entry.id) : config.store.form()}
                class="grid gap-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="entry-name">{t('catalogs.name')}</Label>
                        <Input
                            id="entry-name"
                            name="name"
                            value={entry?.name ?? ''}
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.name} />
                    </div>
                    <TranslationFields
                        id="entry-translations"
                        {locales}
                        translations={entry?.translations ?? {}}
                        original={entry?.original ?? ''}
                        maxlength={limits.name}
                        {errors}
                    />
                    {#if kind === 'services'}
                        <div class="grid gap-1">
                            <Label for="entry-carries">{t('catalogs.carries')}</Label>
                            <select
                                id="entry-carries"
                                name="carries"
                                value={entry?.carries ?? carries[0]}
                                class={select}
                            >
                                {#each carries as option (option)}
                                    <option value={option}>{t(`catalogs.carries.${option}`)}</option>
                                {/each}
                            </select>
                            <InputError message={errors.carries} />
                        </div>
                    {/if}
                    <DialogFooter>
                        {#if entry}
                            <Button
                                type="button"
                                variant="ghost"
                                class="text-destructive-foreground sm:mr-auto"
                                onclick={() => setActive(kind, entry)}
                            >
                                {entry.active ? t('resources.deactivate') : t('resources.reactivate')}
                            </Button>
                        {/if}
                        <Button type="button" variant="outline" onclick={() => (editing = null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>{t('common.save')}</Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {/if}
    </DialogContent>
</Dialog>
