<script module lang="ts">
    import { edit } from '@/routes/admin/settings';

    export const layout = {
        breadcrumbs: [{ title: 'admin.settings.title', href: edit() }],
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import RegionalSettingsController from '@/actions/App/Adapters/Http/Administration/RegionalSettingsController';
    import TenantNameController from '@/actions/App/Adapters/Http/Administration/TenantNameController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { formatting, weekDayName } from '@/lib/format';
    import { t } from '@/lib/i18n';

    type Settings = {
        enabled: string[];
        region: string;
        timeZone: string;
        dateOrder: string;
        weekStart: number;
    };

    let {
        name,
        nameLength,
        externalOrigins,
        settings,
        languages,
        zones,
        dateOrders,
    }: {
        name: string;
        nameLength: number;
        externalOrigins: string[];
        settings: Settings;
        languages: string[];
        zones: string[];
        dateOrders: string[];
    } = $props();

    // Only zones the browser knows too can be chosen (ADR-0038, consequences).
    const known = $derived(
        zones.filter((zone) => {
            if (zone === settings.timeZone) {
                return true;
            }
            try {
                new Intl.DateTimeFormat('en', { timeZone: zone });

                return true;
            } catch {
                return false;
            }
        }),
    );

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead title={t('admin.settings.title')} />

<div class="max-w-xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('admin.settings.title')}
        description={t('admin.settings.description')}
    />

    <Form
        {...TenantNameController.update.form()}
        class="grid gap-2"
        options={{ preserveScroll: true }}
    >
        {#snippet children({ errors, processing })}
            <Label for="tenant_name">{t('admin.settings.name')}</Label>
            <div class="flex flex-wrap gap-2">
                <Input
                    id="tenant_name"
                    name="name"
                    value={name}
                    required
                    maxlength={nameLength}
                    autocomplete="organization"
                    aria-describedby="tenant_name_hint"
                    class="max-w-sm flex-1"
                />
                <Button type="submit" variant="secondary" disabled={processing} data-test="save-name">
                    {t('common.save')}
                </Button>
            </div>
            <p id="tenant_name_hint" class="text-sm text-muted-foreground">
                {t('admin.settings.name_hint', { max: nameLength })}
            </p>
            <InputError message={errors.name} />
        {/snippet}
    </Form>

    <Form
        {...RegionalSettingsController.update.form()}
        class="space-y-6"
        options={{ preserveScroll: true }}
    >
        {#snippet children({ errors, processing })}
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">
                    {t('admin.settings.languages')}
                </legend>
                <input type="hidden" name="enabled[]" value="en" />
                {#each languages as language (language)}
                    <label class="flex min-h-6 items-center gap-2 text-sm">
                        <input
                            class="size-4"
                            type="checkbox"
                            name="enabled[]"
                            value={language}
                            checked={settings.enabled.includes(language)}
                            disabled={language === 'en'}
                        />
                        {t(`language.${language}`)}
                    </label>
                {/each}
                <p class="text-sm text-muted-foreground">
                    {t('admin.settings.languages_hint')}
                </p>
                <InputError message={errors.enabled} />
            </fieldset>

            <div class="grid gap-2">
                <Label for="region">{t('admin.settings.region')}</Label>
                <Input
                    id="region"
                    name="region"
                    value={settings.region}
                    required
                    minlength={2}
                    maxlength={2}
                    autocomplete="off"
                    class="w-24 uppercase"
                />
                <p class="text-sm text-muted-foreground">
                    {t('admin.settings.region_hint')}
                </p>
                <InputError message={errors.region} />
            </div>

            <div class="grid gap-2">
                <Label for="time_zone">{t('admin.settings.time_zone')}</Label>
                <select
                    id="time_zone"
                    name="time_zone"
                    value={settings.timeZone}
                    class={select}
                >
                    {#each known as zone (zone)}
                        <option value={zone}>{zone}</option>
                    {/each}
                </select>
                <InputError message={errors.time_zone} />
            </div>

            <div class="grid gap-2">
                <Label for="date_order">{t('admin.settings.date_order')}</Label>
                <select
                    id="date_order"
                    name="date_order"
                    value={settings.dateOrder}
                    class={select}
                >
                    {#each dateOrders as order (order)}
                        <option value={order}>
                            {t(`admin.settings.date_order_${order}`)}
                        </option>
                    {/each}
                </select>
                <InputError message={errors.date_order} />
            </div>

            <div class="grid gap-2">
                <Label for="week_start">{t('admin.settings.week_start')}</Label>
                <select
                    id="week_start"
                    name="week_start"
                    value={String(settings.weekStart)}
                    class={select}
                >
                    {#each [1, 2, 3, 4, 5, 6, 7] as day (day)}
                        <option value={String(day)}>
                            {weekDayName(day, formatting())}
                        </option>
                    {/each}
                </select>
                <InputError message={errors.week_start} />
            </div>

            <Button type="submit" disabled={processing} data-test="save-settings">
                {t('common.save')}
            </Button>
        {/snippet}
    </Form>

    <section aria-labelledby="origins_heading" class="space-y-2" data-test="external-origins">
        <h2 id="origins_heading" class="text-sm font-medium">
            {t('admin.settings.origins')}
        </h2>
        <p class="text-sm text-muted-foreground">
            {t('admin.settings.origins_hint')}
        </p>
        {#if externalOrigins.length === 0}
            <p class="text-sm">{t('admin.settings.origins_none')}</p>
        {:else}
            <ul class="list-disc pl-5 text-sm">
                {#each externalOrigins as origin (origin)}
                    <li>{origin}</li>
                {/each}
            </ul>
        {/if}
    </section>
</div>
