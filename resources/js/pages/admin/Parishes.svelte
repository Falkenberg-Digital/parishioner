<script module lang="ts">
    import { index } from '@/routes/admin/parishes';

    export const layout = {
        breadcrumbs: [{ title: 'admin.parishes.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, router } from '@inertiajs/svelte';
    import ParishesController from '@/actions/App/Adapters/Http/Administration/ParishesController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import ReorderList from '@/components/resources/ReorderList.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { SegmentedControl } from '@/components/ui/segmented-control';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { t } from '@/lib/i18n';
    import { visible as shown, wholeListSteps } from '@/lib/ordering';

    type Parish = {
        id: number;
        name: string;
        shortCode: string;
        active: boolean;
        region: number | null;
    };
    type Region = { id: number; name: string; active: boolean };

    let {
        parishes,
        regions,
        limits,
    }: {
        parishes: Parish[];
        regions: Region[];
        limits: { name: number; shortCode: number };
    } = $props();

    // A parish may stay in a deactivated region; it is offered for nothing new (ADR-0039 item 6).
    function regionsFor(current: number | null): Region[] {
        return regions.filter((region) => region.active || region.id === current);
    }

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    const regionName = (id: number | null): string | null =>
        regions.find((region) => region.id === id)?.name ?? null;
    type Tab = 'parishes' | 'regions';
    let tab = $state<Tab>('parishes');
    const tabs = $derived([
        { value: 'parishes', label: t('admin.parishes.parishes') },
        { value: 'regions', label: t('admin.parishes.regions') },
    ]);

    // Deactivated entries are hidden unless asked for, and always come last (ADR-0066, ADR-0068).
    let showOff = $state(false);
    const deactivated = $derived(
        (tab === 'parishes' ? parishes : regions).filter((entry) => !entry.active).length,
    );
    const visible = <E extends { id: number; active: boolean }>(entries: E[]): E[] => shown(entries, showOff);
    const inRegion = (region: number | null): Parish[] =>
        visible(parishes).filter((parish) => parish.region === region);

    // One entry at a time: the dialog edits `entry`, or adds a new one when `entry` is null.
    let editing = $state<
        { kind: 'parish'; entry: Parish | null } | { kind: 'region'; entry: Region | null } | null
    >(null);

    // The server moves an entry one place per request, so a drag over several places is several requests.
    // `steps` counts places in the list as shown; the server counts places in the whole list.
    async function moveEntry<E extends { id: number; active: boolean }>(
        entries: E[],
        entry: E,
        steps: number,
        controller: { form: (id: number) => { action: string } },
    ): Promise<void> {
        const global = wholeListSteps(entries, entry, steps, showOff);
        const { action } = controller.form(entry.id);
        for (let done = 0; done < Math.abs(global); done++) {
            await new Promise<void>((resolve) =>
                router.post(action, { step: Math.sign(global) }, { preserveScroll: true, onFinish: () => resolve() }),
            );
        }
    }

    function setActive(action: string, active: boolean): void {
        router.post(action, { active: active ? '0' : '1' }, { preserveScroll: true, onSuccess: () => (editing = null) });
    }
</script>


<AppHead title={t('admin.parishes.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading level={1} title={t('admin.parishes.title')} description={t('admin.parishes.description')} />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <SegmentedControl
            label={t('admin.parishes.title')}
            options={tabs}
            bind:value={() => tab, (value) => (tab = value as Tab)}
        />
        {#if deactivated > 0 || showOff}
            <label class="flex items-center gap-2 text-sm">
                {t('resources.show_deactivated', { count: String(deactivated) })}
                <Switch bind:checked={showOff} data-test="show-deactivated" />
            </label>
        {/if}
    </div>

    {#if tab === 'parishes'}
        <section class="space-y-3" aria-labelledby="parishes-heading">
            <h2 id="parishes-heading" class="sr-only">{t('admin.parishes.parishes')}</h2>
            <div class="flex justify-end">
                <Button type="button" data-test="add-parish" onclick={() => (editing = { kind: 'parish', entry: null })}>
                    {t('admin.parishes.add')}
                </Button>
            </div>
            <ReorderList
                items={visible(parishes)}
                label={(parish) => parish.name}
                onmove={(parish, steps) => moveEntry(parishes, parish, steps, ParishesController.move)}
                test="parish"
            >
                {#snippet row(parish)}
                    <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3">
                        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="font-mono text-sm" title={t('admin.parishes.short_code')}>{parish.shortCode}</span>
                            <span class="font-medium">{parish.name}</span>
                            <span class="text-sm text-muted-foreground">
                                {regionName(parish.region) ?? t('admin.parishes.no_region')}
                            </span>
                            {#if !parish.active}
                                <StatusBadge label={t('admin.parishes.deactivated')} tone="neutral" />
                            {/if}
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onclick={() => (editing = { kind: 'parish', entry: parish })}
                        >
                            {t('common.edit')}<span class="sr-only"> {parish.name}</span>
                        </Button>
                    </div>
                {/snippet}
            </ReorderList>
        </section>
    {:else}
        <section class="space-y-3" aria-labelledby="regions-heading">
            <h2 id="regions-heading" class="sr-only">{t('admin.parishes.regions')}</h2>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">{t('admin.parishes.regions_description')}</p>
                <Button type="button" data-test="add-region" onclick={() => (editing = { kind: 'region', entry: null })}>
                    {t('admin.parishes.add_region')}
                </Button>
            </div>
            {#if visible(regions).length > 0}
                <ReorderList
                    items={visible(regions)}
                    label={(region) => region.name}
                    onmove={(region, steps) => moveEntry(regions, region, steps, ParishesController.moveRegion)}
                    test="region"
                >
                    {#snippet row(region)}
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="font-medium">{region.name}</span>
                                    {#if !region.active}
                                        <StatusBadge label={t('admin.parishes.deactivated')} tone="neutral" />
                                    {/if}
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onclick={() => (editing = { kind: 'region', entry: region })}
                                >
                                    {t('common.edit')}<span class="sr-only"> {region.name}</span>
                                </Button>
                            </div>
                            {@render members(inRegion(region.id))}
                        </div>
                    {/snippet}
                </ReorderList>
            {/if}
            {#if inRegion(null).length > 0}
                <div class="space-y-2 rounded-lg border border-dashed border-border px-3 py-3" data-test="no-region">
                    <span class="font-medium text-muted-foreground">{t('admin.parishes.no_region')}</span>
                    {@render members(inRegion(null))}
                </div>
            {/if}
        </section>
    {/if}
</div>

{#snippet members(list: Parish[])}
    <ul class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
        {#each list as parish (parish.id)}
            <li class="flex items-center gap-2">
                <span class="font-mono text-xs text-muted-foreground">{parish.shortCode}</span>
                <span>{parish.name}</span>
                {#if !parish.active}
                    <StatusBadge label={t('admin.parishes.deactivated')} tone="neutral" />
                {/if}
            </li>
        {/each}
    </ul>
{/snippet}

<Dialog open={editing !== null} onOpenChange={(value: boolean) => !value && (editing = null)}>
    <DialogContent class="max-w-xl">
        {#if editing?.kind === 'parish'}
            {@const parish = editing.entry}
            <DialogTitle>{parish ? parish.name : t('admin.parishes.add')}</DialogTitle>
            <Form
                {...parish ? ParishesController.update.form(parish.id) : ParishesController.store.form()}
                class="grid gap-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="entry-name">{t('admin.parishes.name')}</Label>
                        <Input
                            id="entry-name"
                            name="name"
                            value={parish?.name ?? ''}
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.name} />
                    </div>
                    {#if parish !== null}
                        <div class="grid gap-1">
                            <span class="text-sm font-medium leading-none">{t('admin.parishes.short_code')}</span>
                            <span class="font-mono text-sm" data-test="short-code">{parish.shortCode}</span>
                            <p class="text-sm text-muted-foreground">{t('admin.parishes.short_code_hint')}</p>
                        </div>
                    {:else}
                        <div class="grid gap-1">
                            <Label for="entry-code">{t('admin.parishes.short_code')}</Label>
                            <Input
                                id="entry-code"
                                name="short_code"
                                required
                                maxlength={limits.shortCode}
                                autocomplete="off"
                                class="w-32 uppercase"
                            />
                            <InputError message={errors.short_code} />
                            <p class="text-sm text-muted-foreground">{t('admin.parishes.short_code_hint')}</p>
                        </div>
                    {/if}
                    <div class="grid gap-1">
                        <Label for="entry-region">{t('admin.parishes.region')}</Label>
                        <select
                            id="entry-region"
                            name="region"
                            value={parish?.region == null ? '' : String(parish.region)}
                            class={select}
                        >
                            <option value="">{t('admin.parishes.no_region')}</option>
                            {#each regionsFor(parish?.region ?? null) as region (region.id)}
                                <option value={String(region.id)}>{region.name}</option>
                            {/each}
                        </select>
                        <InputError message={errors.region} />
                    </div>
                    <DialogFooter>
                        {#if parish}
                            <Button
                                type="button"
                                variant="ghost"
                                class="text-destructive-foreground sm:mr-auto"
                                data-test="toggle-parish"
                                onclick={() => setActive(ParishesController.activate.form(parish.id).action, parish.active)}
                            >
                                {parish.active ? t('admin.parishes.deactivate') : t('admin.parishes.reactivate')}
                            </Button>
                        {/if}
                        <Button type="button" variant="outline" onclick={() => (editing = null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" disabled={processing}>{t('common.save')}</Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {:else if editing?.kind === 'region'}
            {@const region = editing.entry}
            <DialogTitle>{region ? region.name : t('admin.parishes.add_region')}</DialogTitle>
            <Form
                {...region ? ParishesController.updateRegion.form(region.id) : ParishesController.storeRegion.form()}
                class="grid gap-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="entry-region-name">{t('admin.parishes.name')}</Label>
                        <Input
                            id="entry-region-name"
                            name="region_name"
                            value={region?.name ?? ''}
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.region_name} />
                    </div>
                    <DialogFooter>
                        {#if region}
                            <Button
                                type="button"
                                variant="ghost"
                                class="text-destructive-foreground sm:mr-auto"
                                onclick={() => setActive(ParishesController.activateRegion.form(region.id).action, region.active)}
                            >
                                {region.active ? t('admin.parishes.deactivate') : t('admin.parishes.reactivate')}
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
