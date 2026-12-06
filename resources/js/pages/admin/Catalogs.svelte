<script module lang="ts">
    import { index } from '@/routes/admin/catalogs';

    export const layout = {
        breadcrumbs: [{ title: 'catalogs.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, page } from '@inertiajs/svelte';
    import CatalogsController from '@/actions/App/Adapters/Http/Administration/CatalogsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import EntryControls from '@/components/resources/EntryControls.svelte';
    import TranslationFields from '@/components/translations/TranslationFields.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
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

    const actions = {
        'block-reasons': {
            store: CatalogsController.storeBlockReason,
            update: CatalogsController.updateBlockReason,
            activate: CatalogsController.activateBlockReason,
            move: CatalogsController.moveBlockReason,
        },
        'rental-statuses': {
            store: CatalogsController.storeRentalStatus,
            update: CatalogsController.updateRentalStatus,
            activate: CatalogsController.activateRentalStatus,
            move: CatalogsController.moveRentalStatus,
        },
    };
</script>

<AppHead title={t('catalogs.title')} />

{#snippet catalog(kind: 'block-reasons' | 'rental-statuses', heading: string, add: string, entries: Entry[])}
    <section class="space-y-4" aria-labelledby={`${kind}-heading`}>
        <h2 id={`${kind}-heading`} class="text-base font-medium">{heading}</h2>
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each entries as entry, position (entry.id)}
                <li class="flex flex-wrap items-end gap-3 p-4" data-test={kind}>
                    <Form
                        {...actions[kind].update.form(entry.id)}
                        class="flex flex-wrap items-end gap-3"
                        options={{ preserveScroll: true }}
                    >
                        {#snippet children({ errors, processing })}
                            <div class="grid gap-1">
                                <Label for={`${kind}-name-${entry.id}`}>{t('catalogs.name')}</Label>
                                <Input
                                    id={`${kind}-name-${entry.id}`}
                                    name="name"
                                    value={entry.original}
                                    required
                                    maxlength={limits.name}
                                    autocomplete="off"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <Button type="submit" variant="outline" disabled={processing}>
                                {t('common.save')}
                            </Button>
                            <TranslationFields
                                id={`${kind}-translations-${entry.id}`}
                                {locales}
                                translations={entry.translations}
                                original={entry.original}
                                maxlength={limits.name}
                                {errors}
                            />
                        {/snippet}
                    </Form>
                    {#if !entry.active}
                        <StatusBadge label={t('catalogs.deactivated')} tone="neutral" />
                    {/if}
                    <EntryControls
                        name={entry.name}
                        {position}
                        count={entries.length}
                        active={entry.active}
                        move={actions[kind].move.form(entry.id)}
                        activate={actions[kind].activate.form(entry.id)}
                    />
                </li>
            {/each}
        </ul>
        <Form
            {...actions[kind].store.form()}
            class="flex flex-wrap items-end gap-3 rounded-lg border border-border p-4"
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <div class="grid gap-1">
                    <Label for={`new-${kind}-name`}>{add}</Label>
                    <Input id={`new-${kind}-name`} name="name" required maxlength={limits.name} autocomplete="off" />
                    <InputError message={errors.name} />
                </div>
                <Button type="submit" disabled={processing} data-test={`add-${kind}`}>{add}</Button>
            {/snippet}
        </Form>
    </section>
{/snippet}

<div class="max-w-4xl space-y-10 p-4">
    <Heading
        level={1}
        title={t('catalogs.title')}
        description={t('catalogs.description')}
    />

    <section class="space-y-4" aria-labelledby="roles-heading">
        <h2 id="roles-heading" class="text-base font-medium">
            {t('catalogs.roles')}
        </h2>
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each roles as role, position (role.id)}
                <li class="flex flex-wrap items-end gap-3 p-4" data-test="role">
                    <Form
                        {...CatalogsController.updateRole.form(role.id)}
                        class="flex flex-wrap items-end gap-3"
                        options={{ preserveScroll: true }}
                    >
                        {#snippet children({ errors, processing })}
                            <div class="grid gap-1">
                                <Label for={`role-name-${role.id}`}>
                                    {t('catalogs.name')}
                                </Label>
                                <Input
                                    id={`role-name-${role.id}`}
                                    name="name"
                                    value={role.original}
                                    required
                                    maxlength={limits.name}
                                    autocomplete="off"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <Button type="submit" variant="outline" disabled={processing}>
                                {t('common.save')}
                            </Button>
                            <TranslationFields
                                id={`role-translations-${role.id}`}
                                {locales}
                                translations={role.translations}
                                original={role.original}
                                maxlength={limits.name}
                                {errors}
                            />
                        {/snippet}
                    </Form>
                    {#if !role.active}
                        <StatusBadge label={t('catalogs.deactivated')} tone="neutral" />
                    {/if}
                    <EntryControls
                        name={role.name}
                        {position}
                        count={roles.length}
                        active={role.active}
                        move={CatalogsController.moveRole.form(role.id)}
                        activate={CatalogsController.activateRole.form(role.id)}
                    />
                </li>
            {/each}
        </ul>

        <Form
            {...CatalogsController.storeRole.form()}
            class="flex flex-wrap items-end gap-3 rounded-lg border border-border p-4"
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <div class="grid gap-1">
                    <Label for="new-role-name">{t('catalogs.add_role')}</Label>
                    <Input
                        id="new-role-name"
                        name="name"
                        required
                        maxlength={limits.name}
                        autocomplete="off"
                    />
                    <InputError message={errors.name} />
                </div>
                <Button type="submit" disabled={processing} data-test="add-role">
                    {t('catalogs.add_role')}
                </Button>
            {/snippet}
        </Form>
    </section>

    <section class="space-y-4" aria-labelledby="services-heading">
        <h2 id="services-heading" class="text-base font-medium">
            {t('catalogs.services')}
        </h2>
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each services as service, position (service.id)}
                <li class="flex flex-wrap items-end gap-3 p-4" data-test="service">
                    <Form
                        {...CatalogsController.updateService.form(service.id)}
                        class="flex flex-wrap items-end gap-3"
                        options={{ preserveScroll: true }}
                    >
                        {#snippet children({ errors, processing })}
                            <div class="grid gap-1">
                                <Label for={`service-name-${service.id}`}>
                                    {t('catalogs.name')}
                                </Label>
                                <Input
                                    id={`service-name-${service.id}`}
                                    name="name"
                                    value={service.original}
                                    required
                                    maxlength={limits.name}
                                    autocomplete="off"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div class="grid gap-1">
                                <Label for={`service-carries-${service.id}`}>
                                    {t('catalogs.carries')}
                                </Label>
                                <select
                                    id={`service-carries-${service.id}`}
                                    name="carries"
                                    value={service.carries}
                                    class={select}
                                >
                                    {#each carries as option (option)}
                                        <option value={option}>
                                            {t(`catalogs.carries.${option}`)}
                                        </option>
                                    {/each}
                                </select>
                                <InputError message={errors.carries} />
                            </div>
                            <Button type="submit" variant="outline" disabled={processing}>
                                {t('common.save')}
                            </Button>
                            <TranslationFields
                                id={`service-translations-${service.id}`}
                                {locales}
                                translations={service.translations}
                                original={service.original}
                                maxlength={limits.name}
                                {errors}
                            />
                        {/snippet}
                    </Form>
                    {#if !service.active}
                        <StatusBadge label={t('catalogs.deactivated')} tone="neutral" />
                    {/if}
                    <EntryControls
                        name={service.name}
                        {position}
                        count={services.length}
                        active={service.active}
                        move={CatalogsController.moveService.form(service.id)}
                        activate={CatalogsController.activateService.form(service.id)}
                    />
                </li>
            {/each}
        </ul>

        <Form
            {...CatalogsController.storeService.form()}
            class="flex flex-wrap items-end gap-3 rounded-lg border border-border p-4"
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <div class="grid gap-1">
                    <Label for="new-service-name">{t('catalogs.add_service')}</Label>
                    <Input
                        id="new-service-name"
                        name="name"
                        required
                        maxlength={limits.name}
                        autocomplete="off"
                    />
                    <InputError message={errors.name} />
                </div>
                <div class="grid gap-1">
                    <Label for="new-service-carries">{t('catalogs.carries')}</Label>
                    <select id="new-service-carries" name="carries" class={select}>
                        {#each carries as option (option)}
                            <option value={option}>{t(`catalogs.carries.${option}`)}</option>
                        {/each}
                    </select>
                    <InputError message={errors.carries} />
                </div>
                <Button type="submit" disabled={processing} data-test="add-service">
                    {t('catalogs.add_service')}
                </Button>
            {/snippet}
        </Form>
        <p class="text-sm text-muted-foreground">{t('catalogs.defaults_hint')}</p>
    </section>

    {@render catalog('block-reasons', t('catalogs.block_reasons'), t('catalogs.add_block_reason'), blockReasons)}
    {@render catalog('rental-statuses', t('catalogs.rental_statuses'), t('catalogs.add_rental_status'), rentalStatuses)}
    <InputError message={(page.props.errors as Record<string, string> | undefined)?.active} />
</div>
