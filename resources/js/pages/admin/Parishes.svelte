<script module lang="ts">
    import { index } from '@/routes/admin/parishes';

    export const layout = {
        breadcrumbs: [{ title: 'admin.parishes.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import ParishesController from '@/actions/App/Adapters/Http/Administration/ParishesController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { t } from '@/lib/i18n';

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
</script>

<AppHead title={t('admin.parishes.title')} />

<div class="max-w-4xl space-y-10 p-4">
    <Heading
        level={1}
        title={t('admin.parishes.title')}
        description={t('admin.parishes.description')}
    />

    <section class="space-y-4" aria-labelledby="parishes-heading">
        <h2 id="parishes-heading" class="text-base font-medium">
            {t('admin.parishes.parishes')}
        </h2>
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each parishes as parish, position (parish.id)}
                <li class="space-y-3 p-4" data-test="parish">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-sm" title={t('admin.parishes.short_code')}>
                            {parish.shortCode}
                        </span>
                        {#if !parish.active}
                            <StatusBadge
                                label={t('admin.parishes.deactivated')}
                                tone="neutral"
                            />
                        {/if}
                    </div>
                    <Form
                        {...ParishesController.update.form(parish.id)}
                        class="flex flex-wrap items-end gap-3"
                        options={{ preserveScroll: true }}
                    >
                        {#snippet children({ errors, processing })}
                            <div class="grid gap-1">
                                <Label for={`parish-name-${parish.id}`}>
                                    {t('admin.parishes.name')}
                                </Label>
                                <Input
                                    id={`parish-name-${parish.id}`}
                                    name="name"
                                    value={parish.name}
                                    required
                                    maxlength={limits.name}
                                    autocomplete="off"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div class="grid gap-1">
                                <Label for={`parish-region-${parish.id}`}>
                                    {t('admin.parishes.region')}
                                </Label>
                                <select
                                    id={`parish-region-${parish.id}`}
                                    name="region"
                                    value={parish.region === null ? '' : String(parish.region)}
                                    class={select}
                                >
                                    <option value="">{t('admin.parishes.no_region')}</option>
                                    {#each regionsFor(parish.region) as region (region.id)}
                                        <option value={String(region.id)}>{region.name}</option>
                                    {/each}
                                </select>
                                <InputError message={errors.region} />
                            </div>
                            <Button type="submit" variant="outline" disabled={processing}>
                                {t('common.save')}
                            </Button>
                        {/snippet}
                    </Form>
                    <div class="flex flex-wrap gap-2">
                        <Form
                            {...ParishesController.move.form(parish.id)}
                            options={{ preserveScroll: true }}
                        >
                            <input type="hidden" name="step" value="-1" />
                            <Button
                                type="submit"
                                variant="ghost"
                                size="sm"
                                disabled={position === 0}
                                aria-label={t('admin.parishes.move_up', { name: parish.name })}
                            >
                                {t('admin.parishes.up')}
                            </Button>
                        </Form>
                        <Form
                            {...ParishesController.move.form(parish.id)}
                            options={{ preserveScroll: true }}
                        >
                            <input type="hidden" name="step" value="1" />
                            <Button
                                type="submit"
                                variant="ghost"
                                size="sm"
                                disabled={position === parishes.length - 1}
                                aria-label={t('admin.parishes.move_down', { name: parish.name })}
                            >
                                {t('admin.parishes.down')}
                            </Button>
                        </Form>
                        <Form
                            {...ParishesController.activate.form(parish.id)}
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                <input
                                    type="hidden"
                                    name="active"
                                    value={parish.active ? '0' : '1'}
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                    data-test="toggle-parish"
                                >
                                    {parish.active
                                        ? t('admin.parishes.deactivate')
                                        : t('admin.parishes.reactivate')}
                                </Button>
                                <InputError message={errors.active} />
                            {/snippet}
                        </Form>
                    </div>
                </li>
            {/each}
        </ul>

        <Form
            {...ParishesController.store.form()}
            class="space-y-4 rounded-lg border border-border p-4"
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <h3 class="text-sm font-medium">{t('admin.parishes.add')}</h3>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="grid gap-1">
                        <Label for="new-parish-name">{t('admin.parishes.name')}</Label>
                        <Input
                            id="new-parish-name"
                            name="name"
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-parish-code">{t('admin.parishes.short_code')}</Label>
                        <Input
                            id="new-parish-code"
                            name="short_code"
                            required
                            maxlength={limits.shortCode}
                            autocomplete="off"
                            class="w-32 uppercase"
                        />
                        <InputError message={errors.short_code} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-parish-region">{t('admin.parishes.region')}</Label>
                        <select id="new-parish-region" name="region" class={select}>
                            <option value="">{t('admin.parishes.no_region')}</option>
                            {#each regionsFor(null) as region (region.id)}
                                <option value={String(region.id)}>{region.name}</option>
                            {/each}
                        </select>
                        <InputError message={errors.region} />
                    </div>
                    <Button type="submit" disabled={processing} data-test="add-parish">
                        {t('admin.parishes.add')}
                    </Button>
                </div>
                <p class="text-sm text-muted-foreground">
                    {t('admin.parishes.short_code_hint')}
                </p>
            {/snippet}
        </Form>
    </section>

    <section class="space-y-4" aria-labelledby="regions-heading">
        <h2 id="regions-heading" class="text-base font-medium">
            {t('admin.parishes.regions')}
        </h2>
        <p class="text-sm text-muted-foreground">
            {t('admin.parishes.regions_description')}
        </p>
        {#if regions.length > 0}
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each regions as region, position (region.id)}
                    <li class="flex flex-wrap items-end gap-3 p-4" data-test="region">
                        <Form
                            {...ParishesController.updateRegion.form(region.id)}
                            class="flex flex-wrap items-end gap-3"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                <div class="grid gap-1">
                                    <Label for={`region-name-${region.id}`}>
                                        {t('admin.parishes.name')}
                                    </Label>
                                    <Input
                                        id={`region-name-${region.id}`}
                                        name="region_name"
                                        value={region.name}
                                        required
                                        maxlength={limits.name}
                                        autocomplete="off"
                                    />
                                    <InputError message={errors.region_name} />
                                </div>
                                <Button type="submit" variant="outline" disabled={processing}>
                                    {t('common.save')}
                                </Button>
                            {/snippet}
                        </Form>
                        {#if !region.active}
                            <StatusBadge
                                label={t('admin.parishes.deactivated')}
                                tone="neutral"
                            />
                        {/if}
                        <Form
                            {...ParishesController.moveRegion.form(region.id)}
                            options={{ preserveScroll: true }}
                        >
                            <input type="hidden" name="step" value="-1" />
                            <Button
                                type="submit"
                                variant="ghost"
                                size="sm"
                                disabled={position === 0}
                                aria-label={t('admin.parishes.move_up', { name: region.name })}
                            >
                                {t('admin.parishes.up')}
                            </Button>
                        </Form>
                        <Form
                            {...ParishesController.moveRegion.form(region.id)}
                            options={{ preserveScroll: true }}
                        >
                            <input type="hidden" name="step" value="1" />
                            <Button
                                type="submit"
                                variant="ghost"
                                size="sm"
                                disabled={position === regions.length - 1}
                                aria-label={t('admin.parishes.move_down', { name: region.name })}
                            >
                                {t('admin.parishes.down')}
                            </Button>
                        </Form>
                        <Form
                            {...ParishesController.activateRegion.form(region.id)}
                            options={{ preserveScroll: true }}
                        >
                            <input
                                type="hidden"
                                name="active"
                                value={region.active ? '0' : '1'}
                            />
                            <Button type="submit" variant="outline" size="sm">
                                {region.active
                                    ? t('admin.parishes.deactivate')
                                    : t('admin.parishes.reactivate')}
                            </Button>
                        </Form>
                    </li>
                {/each}
            </ul>
        {/if}

        <Form
            {...ParishesController.storeRegion.form()}
            class="flex flex-wrap items-end gap-3 rounded-lg border border-border p-4"
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <div class="grid gap-1">
                    <Label for="new-region-name">{t('admin.parishes.add_region')}</Label>
                    <Input
                        id="new-region-name"
                        name="region_name"
                        required
                        maxlength={limits.name}
                        autocomplete="off"
                    />
                    <InputError message={errors.region_name} />
                </div>
                <Button type="submit" disabled={processing} data-test="add-region">
                    {t('admin.parishes.add_region')}
                </Button>
            {/snippet}
        </Form>
    </section>
</div>
