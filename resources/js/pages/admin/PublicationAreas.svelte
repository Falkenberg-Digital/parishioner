<script module lang="ts">
    import { index } from '@/routes/admin/publication-areas';

    export const layout = {
        breadcrumbs: [{ title: 'areas.title', href: index() }],
    };
</script>

<script lang="ts">
    // The tenant's publication areas (ADR-0063): a read-only list in display order and one form at
    // a time, for a new area or for the area being edited; the layer and the area above are fixed
    // when an area is added.
    import { Form } from '@inertiajs/svelte';
    import PublicationAreasController from '@/actions/App/Adapters/Http/Administration/PublicationAreasController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import EntryControls from '@/components/resources/EntryControls.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { t } from '@/lib/i18n';

    type Area = {
        id: number;
        name: string;
        layer: string;
        parent: string | null;
        active: boolean;
    };

    let {
        areas,
        parents,
        layers,
        limits,
    }: {
        areas: Area[];
        parents: { id: number; name: string; layer: string }[];
        layers: string[];
        limits: { name: number };
    } = $props();

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    /** The one thing being edited: an area, a new area, or nothing. */
    let editing = $state<number | 'new' | null>(null);
    let layer = $state('');
    const offered = $derived(
        parents.filter((parent) => parent.layer === (layer || layers[0])),
    );
</script>

<AppHead title={t('areas.title')} />

<div class="max-w-4xl space-y-10 p-4">
    <Heading
        level={1}
        title={t('areas.title')}
        description={t('areas.description')}
    />

    <section class="space-y-4" aria-labelledby="areas-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="areas-heading" class="text-base font-medium">
                {t('areas.list')}
            </h2>
            {#if editing !== 'new'}
                <Button onclick={() => (editing = 'new')} data-test="add-area">
                    {t('areas.add')}
                </Button>
            {/if}
        </div>

        {#if editing === 'new'}
            <Form
                {...PublicationAreasController.store.form()}
                class="space-y-4 rounded-lg border border-border p-4"
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <h3 class="text-sm font-medium">{t('areas.add')}</h3>
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="grid gap-1">
                            <Label for="new-area-name">{t('catalogs.name')}</Label>
                            <Input
                                id="new-area-name"
                                name="name"
                                required
                                maxlength={limits.name}
                                autocomplete="off"
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div class="grid gap-1">
                            <Label for="new-area-layer">{t('areas.layer')}</Label>
                            <select
                                id="new-area-layer"
                                name="layer"
                                class={select}
                                bind:value={layer}
                                required
                            >
                                {#each layers as value (value)}
                                    <option {value}>{t(`catalogs.layer.${value}`)}</option>
                                {/each}
                            </select>
                            <InputError message={errors.layer} />
                        </div>
                        <div class="grid gap-1">
                            <Label for="new-area-parent">{t('areas.parent')}</Label>
                            <select id="new-area-parent" name="parent" class={select}>
                                <option value="">{t('areas.no_parent')}</option>
                                {#each offered as parent (parent.id)}
                                    <option value={parent.id}>{parent.name}</option>
                                {/each}
                            </select>
                            <InputError message={errors.parent} />
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing} data-test="save-area">
                            {t('common.save')}
                        </Button>
                        <Button type="button" variant="outline" onclick={() => (editing = null)}>
                            {t('common.cancel')}
                        </Button>
                    </div>
                {/snippet}
            </Form>
        {/if}

        {#if areas.length === 0}
            <p class="text-sm text-muted-foreground">{t('areas.none')}</p>
        {:else}
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each areas as area, position (area.id)}
                    <li class="space-y-4 p-4" data-test="area">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="font-medium">{area.name}</p>
                                <p class="text-sm text-muted-foreground" data-test="area-place">
                                    {t(`catalogs.layer.${area.layer}`)}{#if area.parent !== null}
                                        · {t('areas.below', { name: area.parent })}{/if}
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                {#if !area.active}
                                    <StatusBadge label={t('catalogs.deactivated')} tone="neutral" />
                                {/if}
                                {#if editing !== area.id}
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onclick={() => (editing = area.id)}
                                        data-test="edit-area"
                                    >
                                        {t('common.edit')}
                                        <span class="sr-only">: {area.name}</span>
                                    </Button>
                                {/if}
                            </div>
                        </div>
                        {#if editing === area.id}
                            <Form
                                {...PublicationAreasController.update.form(area.id)}
                                class="flex flex-wrap items-start gap-3"
                                options={{ preserveScroll: true }}
                                onSuccess={() => (editing = null)}
                            >
                                {#snippet children({ errors, processing })}
                                    <div class="grid gap-1">
                                        <Label for={`area-name-${area.id}`}>
                                            {t('catalogs.name')}
                                        </Label>
                                        <Input
                                            id={`area-name-${area.id}`}
                                            name="name"
                                            value={area.name}
                                            required
                                            maxlength={limits.name}
                                            autocomplete="off"
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div class="flex flex-wrap gap-2 self-end">
                                        <Button type="submit" disabled={processing}>
                                            {t('common.save')}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onclick={() => (editing = null)}
                                        >
                                            {t('common.cancel')}
                                        </Button>
                                    </div>
                                {/snippet}
                            </Form>
                            <EntryControls
                                name={area.name}
                                {position}
                                count={areas.length}
                                active={area.active}
                                move={PublicationAreasController.move.form(area.id)}
                                activate={PublicationAreasController.activate.form(area.id)}
                            />
                        {/if}
                    </li>
                {/each}
            </ul>
        {/if}
    </section>
</div>
