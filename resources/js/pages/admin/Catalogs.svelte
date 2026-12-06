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
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { t } from '@/lib/i18n';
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
        carries,
        limits,
        locales,
    }: {
        roles: Entry[];
        services: Entry[];
        blockReasons: Entry[];
        rentalStatuses: Entry[];
        carries: string[];
        limits: { name: number };
        locales: string[];
    } = $props();

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    type Kind = 'roles' | 'services' | 'block-reasons' | 'rental-statuses';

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
    };

    // One entry at a time: the dialog edits `entry`, or adds a new one of `kind` when `entry` is null.
    let editing = $state<{ kind: Kind; entry: Entry | null } | null>(null);
    const config = $derived(editing ? kinds[editing.kind] : null);

    // Deactivated entries are hidden unless asked for, and always come last (ADR-0066).
    let showOff = $state(false);
    const deactivated = $derived(
        [roles, services, blockReasons, rentalStatuses].reduce(
            (sum, list) => sum + list.filter((entry) => !entry.active).length,
            0,
        ),
    );
    const visible = (entries: Entry[]): Entry[] => [
        ...entries.filter((entry) => entry.active),
        ...(showOff ? entries.filter((entry) => !entry.active) : []),
    ];

    // The server moves an entry one place per request, so a drag over several places is several requests.
    // `steps` counts places in the list as shown; the server counts places in the whole list.
    async function moveEntry(kind: Kind, entries: Entry[], entry: Entry, steps: number): Promise<void> {
        const shown = visible(entries);
        const target = shown[shown.indexOf(entry) + steps];
        const global = entries.indexOf(target) - entries.indexOf(entry);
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

{#snippet catalog(kind: Kind, heading: string, entries: Entry[])}
    <section class="space-y-4" aria-labelledby={`${kind}-heading`}>
        <div class="flex items-center justify-between gap-3">
            <h2 id={`${kind}-heading`} class="text-base font-medium">{heading}</h2>
            <Button
                type="button"
                variant="outline"
                size="sm"
                data-test={`add-${kinds[kind].row}`}
                onclick={() => (editing = { kind, entry: null })}
            >
                {t(kinds[kind].add)}
            </Button>
        </div>
        <ReorderList
            items={visible(entries)}
            label={(entry) => entry.name}
            onmove={(entry, steps) => moveEntry(kind, entries, entry, steps)}
            test={kinds[kind].row}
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
                    <Button type="button" variant="outline" size="sm" onclick={() => (editing = { kind, entry })}>
                        {t('common.edit')}<span class="sr-only"> {entry.name}</span>
                    </Button>
                </div>
            {/snippet}
        </ReorderList>
    </section>
{/snippet}

<div class="max-w-4xl space-y-10 p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <Heading level={1} title={t('catalogs.title')} description={t('catalogs.description')} />
        {#if deactivated > 0 || showOff}
            <label class="flex items-center gap-2 text-sm">
                {t('resources.show_deactivated', { count: String(deactivated) })}
                <Switch bind:checked={showOff} data-test="show-deactivated" />
            </label>
        {/if}
    </div>

    {@render catalog('roles', t('catalogs.roles'), roles)}
    {@render catalog('services', t('catalogs.services'), services)}
    <p class="-mt-6 text-sm text-muted-foreground">{t('catalogs.defaults_hint')}</p>
    {@render catalog('block-reasons', t('catalogs.block_reasons'), blockReasons)}
    {@render catalog('rental-statuses', t('catalogs.rental_statuses'), rentalStatuses)}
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
                            value={entry?.original ?? ''}
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.name} />
                    </div>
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
                    {#if entry}
                        <TranslationFields
                            id="entry-translations"
                            {locales}
                            translations={entry.translations}
                            original={entry.original}
                            maxlength={limits.name}
                            {errors}
                        />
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
