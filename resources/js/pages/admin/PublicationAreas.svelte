<script module lang="ts">
    import { index } from '@/routes/admin/publication-areas';

    export const layout = {
        breadcrumbs: [{ title: 'areas.title', href: index() }],
    };
</script>

<script lang="ts">
    // The tenant's publication areas (ADR-0063) as a list page (ADR-0066, ADR-0068): read-only rows
    // in display order, one dialog to add or edit an area with its names per language, and the
    // deactivated areas behind a switch. The layer and the area above are fixed when an area is added.
    import { Form, page, router } from '@inertiajs/svelte';
    import PublicationAreasController from '@/actions/App/Adapters/Http/Administration/PublicationAreasController';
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
    import { siblingSteps, tree } from '@/lib/ordering';
    import type { Translations } from '@/lib/translations';

    type Area = {
        id: number;
        name: string;
        original: string;
        translations: Translations;
        layer: string;
        parent: string | null;
        parentId: number | null;
        active: boolean;
    };

    let {
        areas,
        parents,
        layers,
        limits,
        locales,
    }: {
        areas: Area[];
        parents: { id: number; name: string; layer: string }[];
        layers: string[];
        limits: { name: number };
        locales: string[];
    } = $props();

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    // One area at a time: the dialog edits `area`, or adds a new one when `area` is null.
    let editing = $state<{ area: Area | null } | null>(null);
    let layer = $state('');
    const offered = $derived(
        parents.filter((parent) => parent.layer === (layer || layers[0])),
    );

    // Deactivated areas are hidden unless asked for, and always come last (ADR-0068).
    let showOff = $state(false);
    const deactivated = $derived(areas.filter((area) => !area.active).length);

    const branches = $derived(tree(areas, showOff));

    // The server moves an area one place per request; `steps` counts places among the siblings as shown,
    // and the move is made in the whole list, so the order inside every branch stays as it was.
    async function move(area: Area, steps: number): Promise<void> {
        const whole = siblingSteps(areas, area, steps, showOff);
        const action = PublicationAreasController.move.form(area.id).action;
        for (let done = 0; done < Math.abs(whole); done++) {
            await new Promise<void>((resolve) =>
                router.post(
                    action,
                    { step: Math.sign(whole) },
                    { preserveScroll: true, onFinish: () => resolve() },
                ),
            );
        }
    }

    function setActive(area: Area): void {
        const form = PublicationAreasController.activate.form(area.id);
        router.put(
            form.action,
            { active: area.active ? '0' : '1' },
            { preserveScroll: true, onSuccess: () => (editing = null) },
        );
    }
</script>

<AppHead title={t('areas.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('areas.title')}
        description={t('areas.description')}
    />

    <section class="space-y-3" aria-labelledby="areas-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="areas-heading" class="text-base font-medium">
                {t('areas.list')}
            </h2>
            <div class="flex flex-wrap items-center gap-4">
                {#if deactivated > 0 || showOff}
                    <label class="flex items-center gap-2 text-sm">
                        {t('resources.show_deactivated', {
                            count: String(deactivated),
                        })}
                        <Switch
                            bind:checked={showOff}
                            data-test="show-deactivated"
                        />
                    </label>
                {/if}
                <Button
                    type="button"
                    onclick={() => {
                        layer = layers[0] ?? '';
                        editing = { area: null };
                    }}
                    data-test="add-area"
                >
                    {t('areas.add')}
                </Button>
            </div>
        </div>

        {#if areas.length === 0}
            <p class="text-sm text-muted-foreground">{t('areas.none')}</p>
        {:else}
            {@render branch(branches.top, true)}
        {/if}
    </section>
    <InputError
        message={(page.props.errors as Record<string, string> | undefined)
            ?.active}
    />
</div>

{#snippet branch(items: Area[], root: boolean)}
    <ReorderList
        {items}
        label={(area) => area.name}
        onmove={move}
        test={root ? 'area' : 'area-below'}
        class={root
            ? 'rounded-lg border border-border'
            : 'mt-2 ml-4 border-l-2 border-border pl-3'}
    >
        {#snippet row(area)}
            <div
                class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3"
            >
                <div>
                    <p class="font-medium">
                        {area.name}
                        {#if branches.below(area).length > 0}
                            <span
                                class="ml-1 rounded bg-muted px-1.5 py-0.5 text-xs font-normal text-muted-foreground"
                                data-test="area-count"
                                >{t('areas.sub', {
                                    count: String(branches.below(area).length),
                                })}</span
                            >
                        {/if}
                    </p>
                    <p
                        class="text-sm text-muted-foreground"
                        data-test="area-place"
                    >
                        {t(`catalogs.layer.${area.layer}`)}{#if area.parent !== null}
                            · {t('areas.below', { name: area.parent })}{/if}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    {#if !area.active}
                        <StatusBadge
                            label={t('catalogs.deactivated')}
                            tone="neutral"
                        />
                    {/if}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onclick={() => (editing = { area })}
                        data-test="edit-area"
                    >
                        {t('common.edit')}<span class="sr-only">
                            {area.name}</span
                        >
                    </Button>
                </div>
            </div>
        {/snippet}
        {#snippet below(area)}
            {#if branches.below(area).length > 0}
                <div class="basis-full">
                    {@render branch(branches.below(area), false)}
                </div>
            {/if}
        {/snippet}
    </ReorderList>
{/snippet}

<Dialog
    open={editing !== null}
    onOpenChange={(value: boolean) => !value && (editing = null)}
>
    <DialogContent class="max-w-xl">
        {#if editing}
            {@const area = editing.area}
            <DialogTitle>{area ? area.name : t('areas.add')}</DialogTitle>
            <Form
                {...area
                    ? PublicationAreasController.update.form(area.id)
                    : PublicationAreasController.store.form()}
                class="grid gap-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="area-name">{t('catalogs.name')}</Label>
                        <Input
                            id="area-name"
                            name="name"
                            value={area?.name ?? ''}
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.name} />
                    </div>
                    <TranslationFields
                        id="area-translations"
                        {locales}
                        translations={area?.translations ?? {}}
                        original={area?.original ?? ''}
                        maxlength={limits.name}
                        {errors}
                    />
                    {#if area === null}
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-1">
                                <Label for="area-layer">{t('areas.layer')}</Label>
                                <select
                                    id="area-layer"
                                    name="layer"
                                    class={select}
                                    bind:value={layer}
                                    required
                                >
                                    {#each layers as value (value)}
                                        <option {value}
                                            >{t(`catalogs.layer.${value}`)}</option
                                        >
                                    {/each}
                                </select>
                                <InputError message={errors.layer} />
                            </div>
                            <div class="grid gap-1">
                                <Label for="area-parent"
                                    >{t('areas.parent')}</Label
                                >
                                <select
                                    id="area-parent"
                                    name="parent"
                                    class={select}
                                >
                                    <option value="">{t('areas.no_parent')}</option>
                                    {#each offered as parent (parent.id)}
                                        <option value={parent.id}
                                            >{parent.name}</option
                                        >
                                    {/each}
                                </select>
                                <InputError message={errors.parent} />
                            </div>
                        </div>
                    {/if}
                    <DialogFooter>
                        {#if area}
                            <Button
                                type="button"
                                variant="ghost"
                                class="text-destructive-foreground sm:mr-auto"
                                onclick={() => setActive(area)}
                                data-test="toggle-area"
                            >
                                {area.active
                                    ? t('resources.deactivate')
                                    : t('resources.reactivate')}
                            </Button>
                        {/if}
                        <Button
                            type="button"
                            variant="outline"
                            onclick={() => (editing = null)}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing}
                            data-test="save-area"
                        >
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {/if}
    </DialogContent>
</Dialog>
