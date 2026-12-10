<script module lang="ts">
    import { edit } from '@/routes/admin/settings';

    export const layout = {
        breadcrumbs: [{ title: 'admin.settings.title', href: edit() }],
    };
</script>

<script lang="ts">
    import { Form, page } from '@inertiajs/svelte';
    import RegionalSettingsController from '@/actions/App/Adapters/Http/Administration/RegionalSettingsController';
    import ConflictSettingsController from '@/actions/App/Adapters/Http/Administration/ConflictSettingsController';
    import DefaultStartPageController from '@/actions/App/Adapters/Http/Administration/DefaultStartPageController';
    import ExportSettingsController from '@/actions/App/Adapters/Http/Administration/ExportSettingsController';
    import ModuleSettingsController from '@/actions/App/Adapters/Http/Administration/ModuleSettingsController';
    import FeedSettingsController from '@/actions/App/Adapters/Http/Administration/FeedSettingsController';
    import PublishingSettingsController from '@/actions/App/Adapters/Http/Administration/PublishingSettingsController';
    import NoticeScheduleController from '@/actions/App/Adapters/Http/Administration/NoticeScheduleController';
    import UploadSettingsController from '@/actions/App/Adapters/Http/Administration/UploadSettingsController';
    import TenantNameController from '@/actions/App/Adapters/Http/Administration/TenantNameController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { formatDateTime, formatting, weekDayName } from '@/lib/format';
    import { locale, t } from '@/lib/i18n';
    import { regionChoices } from '@/lib/regions';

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
        uploads,
        uploadTypes,
        uploadRanges,
        conflicts,
        publishing,
        publicOutput,
        feeds,
        exports,
        website,
        notices,
        startPage,
        modules,
    }: {
        name: string;
        nameLength: number;
        externalOrigins: string[];
        settings: Settings;
        languages: string[];
        zones: string[];
        dateOrders: string[];
        uploads: { types: string[]; fileMegabytes: number; tenantMegabytes: number; usedMegabytes: number };
        uploadTypes: { value: string; label: string }[];
        uploadRanges: { file: [number, number]; tenant: [number, number] };
        conflicts: { periodDays: number; range: [number, number] };
        publishing: { roomApproval: boolean; homeSlots: number; minSlots: number; maxSlots: number };
        website: {
            address: string | null;
            hasKey: boolean;
            records: { kind: string; title: string; areas: string[]; state: string | null; attemptedAt: number | null; reason: string | null }[];
        };
        publicOutput: { origins: string[]; clientLimit: number; tenantLimit: number; range: [number, number]; maxOrigins: number; address: string };
        feeds: {
            interval: number;
            tokenLimit: number;
            tenantLimit: number;
            intervalRange: [number, number];
            limitRange: [number, number];
            times: { kind: string; times: [string, string] }[];
        };
        exports: { cap: number; days: number; capRange: [number, number]; daysRange: [number, number]; bytes: number };
        notices: { digestTime: string; maxAge: number | null; maxAgeLimit: number };
        startPage: { default: string; choices: string[] };
        modules: { name: string; on: boolean }[];
    } = $props();

    // A new signing key comes once, with the answer that made it (ADR-0100 item 12).
    const newKey = $derived((page.flash as { websiteKey?: string } | undefined)?.websiteKey ?? null);
    const dateTimes = $derived(formatting());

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

    // The countries the browser knows, in the reader's language.
    const regions = $derived(regionChoices(locale(), settings.region));

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead title={t('admin.settings.title')} />

<div class="max-w-5xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('admin.settings.title')}
        description={t('admin.settings.description')}
    />

    <div class="lg:grid lg:grid-cols-[12rem_minmax(0,1fr)] lg:gap-8">
        <nav
            aria-label={t('admin.settings.sections')}
            data-test="settings-sections"
            class="lg:sticky lg:top-4 lg:self-start"
        >
            <ul class="flex flex-wrap gap-x-4 gap-y-1 lg:block lg:space-y-1">
                <li>
                    <a
                        href="#settings-general"
                        class="inline-flex min-h-6 items-center text-sm underline-offset-4 hover:underline"
                    >
                        {t('admin.settings.section.general')}
                    </a>
                </li>
                <li>
                    <a
                        href="#settings-bookings"
                        class="inline-flex min-h-6 items-center text-sm underline-offset-4 hover:underline"
                    >
                        {t('admin.settings.section.bookings')}
                    </a>
                </li>
                <li>
                    <a
                        href="#settings-publishing"
                        class="inline-flex min-h-6 items-center text-sm underline-offset-4 hover:underline"
                    >
                        {t('admin.settings.section.publishing')}
                    </a>
                </li>
                <li>
                    <a
                        href="#settings-exports"
                        class="inline-flex min-h-6 items-center text-sm underline-offset-4 hover:underline"
                    >
                        {t('admin.settings.section.exports')}
                    </a>
                </li>
                <li>
                    <a
                        href="#settings-notifications"
                        class="inline-flex min-h-6 items-center text-sm underline-offset-4 hover:underline"
                    >
                        {t('admin.settings.section.notifications')}
                    </a>
                </li>
                <li>
                    <a
                        href="#settings-system"
                        class="inline-flex min-h-6 items-center text-sm underline-offset-4 hover:underline"
                    >
                        {t('admin.settings.section.system')}
                    </a>
                </li>
            </ul>
        </nav>

        <div class="max-w-xl space-y-6">
            <section
                id="settings-general"
                aria-labelledby="settings-general-heading"
                class="scroll-mt-4 space-y-6"
            >
                <h2 id="settings-general-heading" class="text-lg font-semibold">
                    {t('admin.settings.section.general')}
                </h2>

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
                            <Button type="submit" disabled={processing} data-test="save-name">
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
                        <h3 class="text-base font-medium">
                            {t('admin.settings.section.region')}
                        </h3>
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
                                        checked={language === 'en' ||
                                            settings.enabled.includes(language)}
                                        disabled={language === 'en'}
                                    />
                                    {t(`language.${language}`)}
                                    {#if language === 'en'}
                                        <span class="text-xs text-muted-foreground">
                                            ({t('admin.settings.always_on')})
                                        </span>
                                    {/if}
                                </label>
                            {/each}
                            <p class="text-sm text-muted-foreground">
                                {t('admin.settings.languages_hint')}
                            </p>
                            <InputError message={errors.enabled} />
                        </fieldset>

                        <div class="grid gap-2">
                            <Label for="region">{t('admin.settings.region')}</Label>
                            <select
                                id="region"
                                name="region"
                                class={select}
                                value={settings.region}
                                required
                                aria-describedby="region_hint"
                            >
                                {#each regions as region (region.code)}
                                    <option value={region.code}>{region.name}</option>
                                {/each}
                            </select>
                            <p id="region_hint" class="text-sm text-muted-foreground">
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
            </section>

            <section
                id="settings-bookings"
                aria-labelledby="settings-bookings-heading"
                class="scroll-mt-4 space-y-6 border-t border-border pt-6"
            >
                <h2 id="settings-bookings-heading" class="text-lg font-semibold">
                    {t('admin.settings.section.bookings')}
                </h2>

                <Form
                    {...UploadSettingsController.update.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.uploads.title')}</h3>
                        <p class="text-sm text-muted-foreground">{t('admin.uploads.hint')}</p>
                        <fieldset class="grid gap-2">
                            <legend class="mb-2 text-sm font-medium">{t('admin.uploads.types')}</legend>
                            <div class="flex flex-wrap gap-x-6 gap-y-1">
                                {#each uploadTypes as type (type.value)}
                                    <label class="flex min-h-6 items-center gap-2 text-sm">
                                        <input
                                            class="size-4"
                                            type="checkbox"
                                            name="types[]"
                                            value={type.value}
                                            checked={uploads.types.includes(type.value)}
                                        />
                                        {type.label}
                                    </label>
                                {/each}
                            </div>
                            <InputError message={errors.types} />
                        </fieldset>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="file_megabytes">{t('admin.uploads.file_megabytes')}</Label>
                                <Input
                                    id="file_megabytes"
                                    name="file_megabytes"
                                    type="number"
                                    min={uploadRanges.file[0]}
                                    max={uploadRanges.file[1]}
                                    value={String(uploads.fileMegabytes)}
                                    required
                                />
                                <InputError message={errors.file_megabytes} />
                            </div>
                            <div class="grid gap-2">
                                <Label for="tenant_megabytes">{t('admin.uploads.tenant_megabytes')}</Label>
                                <Input
                                    id="tenant_megabytes"
                                    name="tenant_megabytes"
                                    type="number"
                                    min={uploadRanges.tenant[0]}
                                    max={uploadRanges.tenant[1]}
                                    value={String(uploads.tenantMegabytes)}
                                    required
                                />
                                <InputError message={errors.tenant_megabytes} />
                            </div>
                        </div>
                        <p class="text-sm text-muted-foreground" data-test="uploads-used">
                            {t('admin.uploads.used', { used: String(uploads.usedMegabytes), total: String(uploads.tenantMegabytes) })}
                        </p>
                        <Button type="submit" disabled={processing} data-test="save-uploads">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>

                <Form
                    {...ConflictSettingsController.update.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.conflicts.title')}</h3>
                        <div class="grid max-w-sm gap-2">
                            <Label for="period_days">{t('admin.conflicts.period_days')}</Label>
                            <Input
                                id="period_days"
                                name="period_days"
                                type="number"
                                min={conflicts.range[0]}
                                max={conflicts.range[1]}
                                value={String(conflicts.periodDays)}
                                required
                                aria-describedby="period_days_hint"
                            />
                            <p id="period_days_hint" class="text-sm text-muted-foreground">{t('admin.conflicts.hint')}</p>
                            <InputError message={errors.period_days} />
                        </div>
                        <Button type="submit" disabled={processing} data-test="save-conflicts">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>
            </section>

            <section
                id="settings-publishing"
                aria-labelledby="settings-publishing-heading"
                class="scroll-mt-4 space-y-6 border-t border-border pt-6"
            >
                <h2 id="settings-publishing-heading" class="text-lg font-semibold">
                    {t('admin.settings.section.publishing')}
                </h2>

                <Form
                    {...PublishingSettingsController.update.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.publishing.title')}</h3>
                        <div class="grid max-w-xl gap-2">
                            <input type="hidden" name="room_approval" value="0" />
                            <label class="flex min-h-9 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    name="room_approval"
                                    value="1"
                                    class="size-4 accent-primary"
                                    checked={publishing.roomApproval}
                                    aria-describedby="room_approval_hint"
                                    data-test="room-approval"
                                />
                                {t('admin.publishing.room_approval')}
                            </label>
                            <p id="room_approval_hint" class="text-sm text-muted-foreground">{t('admin.publishing.room_approval_hint')}</p>
                            <InputError message={errors.room_approval} />
                        </div>
                        <Button type="submit" disabled={processing} data-test="save-publishing">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>

                <Form
                    {...PublishingSettingsController.slots.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.publishing.slots_title')}</h3>
                        <div class="grid max-w-xs gap-1">
                            <Label for="home_slots">{t('admin.publishing.slots')}</Label>
                            <Input
                                id="home_slots"
                                name="home_slots"
                                type="number"
                                min={publishing.minSlots}
                                max={publishing.maxSlots}
                                value={publishing.homeSlots}
                                required
                                aria-describedby="home_slots_hint"
                                data-test="home-slots"
                            />
                            <p id="home_slots_hint" class="text-sm text-muted-foreground">{t('admin.publishing.slots_hint')}</p>
                            <InputError message={errors.home_slots} />
                        </div>
                        <Button type="submit" disabled={processing} data-test="save-home-slots">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>

                <Form
                    {...PublishingSettingsController.output.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors,processing })}
                        <h3 class="text-base font-medium">{t('admin.public_output.title')}</h3>
                        <p class="text-sm text-muted-foreground">
                            {t('admin.public_output.address')} <code class="break-all" data-test="public-address">{publicOutput.address}</code>
                        </p>
                        <div class="grid max-w-lg gap-1">
                            <Label for="public_origins">{t('admin.public_output.origins')}</Label>
                            <textarea
                                id="public_origins"
                                name="origins"
                                rows="4"
                                maxlength="4000"
                                class="rounded-md border border-input bg-background px-3 py-2 font-mono text-sm"
                                aria-describedby="public_origins_hint"
                                data-test="public-origins"
                                value={publicOutput.origins.join('\n')}
                            ></textarea>
                            <p id="public_origins_hint" class="text-sm text-muted-foreground">
                                {t('admin.public_output.origins_hint', { count: publicOutput.maxOrigins })}
                            </p>
                            <InputError message={errors.origins} />
                        </div>
                        <div class="grid max-w-lg gap-4 sm:grid-cols-2">
                            <div class="grid gap-1">
                                <Label for="limit_client">{t('admin.public_output.limit_client')}</Label>
                                <Input id="limit_client" name="limit_client" type="number" min={publicOutput.range[0]} max={publicOutput.range[1]} value={publicOutput.clientLimit} required data-test="limit-client" />
                                <InputError message={errors.limit_client} />
                            </div>
                            <div class="grid gap-1">
                                <Label for="limit_tenant">{t('admin.public_output.limit_tenant')}</Label>
                                <Input id="limit_tenant" name="limit_tenant" type="number" min={publicOutput.range[0]} max={publicOutput.range[1]} value={publicOutput.tenantLimit} required data-test="limit-tenant" />
                                <InputError message={errors.limit_tenant} />
                            </div>
                        </div>
                        <p class="text-sm text-muted-foreground">{t('admin.public_output.limits_hint')}</p>
                        <Button type="submit" disabled={processing} data-test="save-public-output">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>

                <!-- Calendar feeds (INT-CAL-009, INT-CAL-018, INT-CAL-020, ADR-0102 items 7, 10 and 11). -->
                <Form {...FeedSettingsController.update.form()} class="space-y-4" options={{ preserveScroll: true }}>
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.feeds.title')}</h3>
                        <div class="grid max-w-lg gap-4 sm:grid-cols-3">
                            <div class="grid gap-1">
                                <Label for="feed_interval">{t('admin.feeds.interval')}</Label>
                                <Input id="feed_interval" name="interval" type="number" min={feeds.intervalRange[0]} max={feeds.intervalRange[1]} value={feeds.interval} required data-test="feed-interval" />
                                <InputError message={errors.interval} />
                            </div>
                            <div class="grid gap-1">
                                <Label for="feed_limit_token">{t('admin.feeds.limit_token')}</Label>
                                <Input id="feed_limit_token" name="limit_token" type="number" min={feeds.limitRange[0]} max={feeds.limitRange[1]} value={feeds.tokenLimit} required data-test="feed-limit-token" />
                                <InputError message={errors.limit_token} />
                            </div>
                            <div class="grid gap-1">
                                <Label for="feed_limit_tenant">{t('admin.feeds.limit_tenant')}</Label>
                                <Input id="feed_limit_tenant" name="limit_tenant" type="number" min={feeds.limitRange[0]} max={feeds.limitRange[1]} value={feeds.tenantLimit} required data-test="feed-limit-tenant" />
                                <InputError message={errors.limit_tenant} />
                            </div>
                        </div>
                        <fieldset class="grid max-w-lg gap-2">
                            <legend class="text-sm font-medium">{t('admin.feeds.times')}</legend>
                            <p class="text-sm text-muted-foreground">{t('admin.feeds.times_hint')}</p>
                            {#each feeds.times as entry (entry.kind)}
                                <div class="grid grid-cols-[8rem_1fr_1fr] items-center gap-2 text-sm">
                                    <span>{t(`bookings.kind.${entry.kind}`)}</span>
                                    <Input name={`start_${entry.kind}`} type="time" value={entry.times[0]} required aria-label={t('admin.feeds.start_of', { kind: t(`bookings.kind.${entry.kind}`) })} data-test={`feed-start-${entry.kind}`} />
                                    <Input name={`end_${entry.kind}`} type="time" value={entry.times[1]} required aria-label={t('admin.feeds.end_of', { kind: t(`bookings.kind.${entry.kind}`) })} data-test={`feed-end-${entry.kind}`} />
                                </div>
                            {/each}
                            <InputError message={errors.times} />
                        </fieldset>
                        <Button type="submit" disabled={processing} data-test="save-feeds">{t('common.save')}</Button>
                    {/snippet}
                </Form>

                <Form
                    {...PublishingSettingsController.website.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.website.title')}</h3>
                        <div class="grid max-w-lg gap-1">
                            <Label for="website_address">{t('admin.website.address')}</Label>
                            <Input id="website_address" name="address" type="url" maxlength={500} value={website.address ?? ''} placeholder={t('admin.website.address_example')} aria-describedby="website_address_hint" data-test="website-address" />
                            <p id="website_address_hint" class="text-sm text-muted-foreground">{t('admin.website.address_hint')}</p>
                            <InputError message={errors.address} />
                        </div>
                        <Button type="submit" disabled={processing} data-test="save-website">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>

                <Form
                    {...PublishingSettingsController.key.form()}
                    class="space-y-2"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ processing })}
                        <p class="text-sm text-muted-foreground">{website.hasKey ? t('admin.website.key_present') : t('admin.website.key_missing')}</p>
                        {#if newKey !== null}
                            <p class="text-sm" role="status">{t('admin.website.key_once')}</p>
                            <code class="block max-w-lg rounded-md border px-3 py-2 font-mono text-sm break-all" data-test="website-key">{newKey}</code>
                        {/if}
                        <Button type="submit" variant="outline" disabled={processing} data-test="new-website-key">
                            {t('admin.website.new_key')}
                        </Button>
                    {/snippet}
                </Form>

                <section class="space-y-2" aria-labelledby="website-records">
                    <h3 id="website-records" class="text-base font-medium">{t('admin.website.records')}</h3>
                    {#if website.records.length === 0}
                        <p class="text-sm text-muted-foreground">{t('admin.website.no_records')}</p>
                    {:else}
                        <table class="w-full max-w-3xl text-sm" data-test="website-records">
                            <thead>
                                <tr class="text-left">
                                    <th class="py-1 pr-4 font-medium">{t('admin.website.record')}</th>
                                    <th class="py-1 pr-4 font-medium">{t('admin.website.areas')}</th>
                                    <th class="py-1 font-medium">{t('admin.website.delivery')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each website.records as record (record.kind + record.title)}
                                    <tr class="border-t">
                                        <td class="py-1 pr-4">{t(`admin.website.kind.${record.kind}`)}: {record.title}</td>
                                        <td class="py-1 pr-4">{record.areas.join(', ')}</td>
                                        <td class="py-1">
                                            {record.state === null ? '–' : t(`website.state.${record.state}`)}{#if record.attemptedAt !== null}, {formatDateTime(record.attemptedAt, dateTimes)}{/if}{#if record.reason !== null}
                                                ({record.reason}){/if}
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    {/if}
                </section>
            </section>

            <section
                id="settings-exports"
                aria-labelledby="settings-exports-heading"
                class="scroll-mt-4 space-y-6 border-t border-border pt-6"
            >
                <h2 id="settings-exports-heading" class="text-lg font-semibold">
                    {t('admin.settings.section.exports')}
                </h2>

                <!-- File exports (INT-EXP-021, NFR-OPS-015, ADR-0103 items 5 and 7). -->
                <Form {...ExportSettingsController.update.form()} class="space-y-4" options={{ preserveScroll: true }}>
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.exports.title')}</h3>
                        <div class="grid max-w-lg gap-4 sm:grid-cols-2">
                            <div class="grid gap-1">
                                <Label for="export_cap">{t('admin.exports.cap')}</Label>
                                <Input id="export_cap" name="cap" type="number" min={exports.capRange[0]} max={exports.capRange[1]} value={exports.cap} required data-test="export-cap" />
                                <InputError message={errors.cap} />
                            </div>
                            <div class="grid gap-1">
                                <Label for="export_days">{t('admin.exports.days')}</Label>
                                <Input id="export_days" name="days" type="number" min={exports.daysRange[0]} max={exports.daysRange[1]} value={exports.days} required data-test="export-days" />
                                <InputError message={errors.days} />
                            </div>
                        </div>
                        <p class="text-sm text-muted-foreground" data-test="export-storage">{t('admin.exports.storage', { kilobytes: Math.round(exports.bytes / 1024) })}</p>
                        <Button type="submit" disabled={processing} data-test="save-exports">{t('common.save')}</Button>
                    {/snippet}
                </Form>
            </section>

            <section
                id="settings-notifications"
                aria-labelledby="settings-notifications-heading"
                class="scroll-mt-4 space-y-6 border-t border-border pt-6"
            >
                <h2 id="settings-notifications-heading" class="text-lg font-semibold">
                    {t('admin.settings.section.notifications')}
                </h2>

                <Form
                    {...NoticeScheduleController.update.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.notices.title')}</h3>
                        <div class="grid max-w-sm gap-2">
                            <Label for="digest_time">{t('admin.notices.digest_time')}</Label>
                            <Input
                                id="digest_time"
                                name="digest_time"
                                type="time"
                                value={notices.digestTime}
                                required
                                aria-describedby="digest_time_hint"
                            />
                            <p id="digest_time_hint" class="text-sm text-muted-foreground">{t('admin.notices.digest_time_hint')}</p>
                            <InputError message={errors.digest_time} />
                        </div>
                        <div class="grid max-w-sm gap-2">
                            <Label for="max_age">{t('admin.notices.max_age')}</Label>
                            <Input
                                id="max_age"
                                name="max_age"
                                type="number"
                                min="1"
                                max={notices.maxAgeLimit}
                                value={notices.maxAge === null ? '' : String(notices.maxAge)}
                                aria-describedby="max_age_hint"
                            />
                            <p id="max_age_hint" class="text-sm text-muted-foreground">{t('admin.notices.max_age_hint')}</p>
                            <InputError message={errors.max_age} />
                        </div>
                        <Button type="submit" disabled={processing} data-test="save-notices">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>
            </section>

            <section
                id="settings-system"
                aria-labelledby="settings-system-heading"
                class="scroll-mt-4 space-y-6 border-t border-border pt-6"
            >
                <h2 id="settings-system-heading" class="text-lg font-semibold">
                    {t('admin.settings.section.system')}
                </h2>

                <Form
                    {...DefaultStartPageController.update.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.start_page.title')}</h3>
                        <div class="grid max-w-sm gap-2">
                            <Label for="default_start_page">{t('admin.start_page.default')}</Label>
                            <select
                                id="default_start_page"
                                name="default_start_page"
                                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                aria-describedby="default_start_page_hint"
                            >
                                {#each startPage.choices as offered (offered)}
                                    <option value={offered} selected={offered === startPage.default}>{t(`start_page.choice.${offered}`)}</option>
                                {/each}
                            </select>
                            <p id="default_start_page_hint" class="text-sm text-muted-foreground">{t('admin.start_page.hint')}</p>
                            <InputError message={errors.default_start_page} />
                        </div>
                        <Button type="submit" disabled={processing} data-test="save-default-start-page">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>

                <Form
                    {...ModuleSettingsController.update.form()}
                    class="space-y-4"
                    options={{ preserveScroll: true }}
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-base font-medium">{t('admin.modules.title')}</h3>
                        <div class="grid max-w-xl gap-2">
                            {#each modules as module (module.name)}
                                <input type="hidden" name={module.name} value="0" />
                                <label class="flex min-h-9 items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name={module.name}
                                        value="1"
                                        class="size-4 accent-primary"
                                        checked={module.on}
                                        aria-describedby={`module_${module.name}_hint`}
                                        data-test={`module-${module.name}`}
                                    />
                                    {t(`admin.modules.${module.name}`)}
                                </label>
                                <p id={`module_${module.name}_hint`} class="text-sm text-muted-foreground">{t(`admin.modules.${module.name}_hint`)}</p>
                                <InputError message={errors[module.name]} />
                            {/each}
                        </div>
                        <Button type="submit" disabled={processing} data-test="save-modules">
                            {t('common.save')}
                        </Button>
                    {/snippet}
                </Form>

                <section aria-labelledby="origins_heading" class="space-y-2" data-test="external-origins">
                    <h3 id="origins_heading" class="text-base font-medium">
                        {t('admin.settings.origins')}
                    </h3>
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
            </section>
        </div>
    </div>
</div>
