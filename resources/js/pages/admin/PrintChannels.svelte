<script module lang="ts">
    import { index } from '@/routes/admin/print-channels';

    export const layout = {
        breadcrumbs: [{ title: 'admin.print_channels.title', href: index() }],
    };
</script>

<script lang="ts">
    // The tenant's print channels (ADR-0098 items 1, 4, 5 and 7) as a list page (ADR-0066, ADR-0068):
    // read-only rows in display order, one dialog to add or rename a channel, one to choose the columns
    // of its lists, and its dates below the row that is opened.
    import { Form, page, router } from '@inertiajs/svelte';
    import PrintChannelsController from '@/actions/App/Adapters/Http/Administration/PrintChannelsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import ReorderList from '@/components/resources/ReorderList.svelte';
    import TranslationFields from '@/components/translations/TranslationFields.svelte';
    import { Button } from '@/components/ui/button';
    import { ColourPalette } from '@/components/ui/colour-palette';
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
    import { formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { visible as shown, wholeListSteps } from '@/lib/ordering';
    import { formatDay } from '@/lib/series';
    import type { Translations } from '@/lib/translations';

    type PrintDate = {
        id: number;
        kind: string;
        day: string;
        label: string;
        colour: string | null;
    };

    type Channel = {
        id: number;
        name: string;
        original: string;
        translations: Translations;
        active: boolean;
        columns: string[] | null;
        dates: PrintDate[];
    };

    let {
        channels,
        columnChoices,
        kinds,
        limits,
        locales,
    }: {
        channels: Channel[];
        columnChoices: { name: string; label: string }[];
        kinds: string[];
        limits: { name: number; label: number; days: number };
        locales: string[];
    } = $props();

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    // One channel in the name dialog (null adds one), one in the column dialog, one opened for its dates.
    let editing = $state<{ channel: Channel | null } | null>(null);
    let choosing = $state<Channel | null>(null);
    let opened = $state<number | null>(null);
    // The one date being edited, or 'new' for the form that adds dates.
    let dating = $state<number | 'new' | null>(null);

    // Deactivated channels are hidden unless asked for, and always come last (ADR-0068).
    let showOff = $state(false);
    const deactivated = $derived(channels.filter((channel) => !channel.active).length);
    const listed = $derived(shown(channels, showOff));

    async function move(channel: Channel, steps: number): Promise<void> {
        const whole = wholeListSteps(channels, channel, steps, showOff);
        const action = PrintChannelsController.move.form(channel.id).action;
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

    function setActive(channel: Channel): void {
        router.put(
            PrintChannelsController.activate.form(channel.id).action,
            { active: channel.active ? '0' : '1' },
            { preserveScroll: true, onSuccess: () => (editing = null) },
        );
    }

    function columnLabel(name: string): string {
        return columnChoices.find((choice) => choice.name === name)?.label ?? name;
    }
</script>

<AppHead title={t('admin.print_channels.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('admin.print_channels.title')}
        description={t('admin.print_channels.description')}
    />

    <section class="space-y-3" aria-labelledby="channels-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="channels-heading" class="text-base font-medium">
                {t('admin.print_channels.list')}
            </h2>
            <div class="flex flex-wrap items-center gap-4">
                {#if deactivated > 0 || showOff}
                    <label class="flex items-center gap-2 text-sm">
                        {t('resources.show_deactivated', { count: String(deactivated) })}
                        <Switch bind:checked={showOff} data-test="show-deactivated" />
                    </label>
                {/if}
                <Button type="button" onclick={() => (editing = { channel: null })} data-test="add-channel">
                    {t('admin.print_channels.add')}
                </Button>
            </div>
        </div>

        {#if channels.length === 0}
            <p class="text-sm text-muted-foreground">{t('admin.print_channels.none')}</p>
        {:else}
            <ReorderList items={listed} label={(channel) => channel.name} onmove={move} test="channel">
                {#snippet row(channel)}
                    <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-medium">{channel.name}</p>
                            <p class="text-sm text-muted-foreground" data-test="channel-summary">
                                {t('admin.print_channels.dates_count', { count: String(channel.dates.length) })} ·
                                {channel.columns === null
                                    ? t('admin.print_channels.columns_of_list')
                                    : channel.columns.map(columnLabel).join(', ')}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            {#if !channel.active}
                                <StatusBadge label={t('catalogs.deactivated')} tone="neutral" />
                            {/if}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                aria-expanded={opened === channel.id}
                                onclick={() => {
                                    opened = opened === channel.id ? null : channel.id;
                                    dating = null;
                                }}
                                data-test="channel-dates"
                            >
                                {t('admin.print_channels.dates')}<span class="sr-only"> {channel.name}</span>
                            </Button>
                            <Button type="button" variant="outline" size="sm" onclick={() => (choosing = channel)} data-test="channel-columns">
                                {t('admin.print_channels.columns')}<span class="sr-only"> {channel.name}</span>
                            </Button>
                            <Button type="button" variant="outline" size="sm" onclick={() => (editing = { channel })} data-test="edit-channel">
                                {t('common.edit')}<span class="sr-only"> {channel.name}</span>
                            </Button>
                        </div>
                    </div>
                {/snippet}
                {#snippet below(channel)}
                    {#if opened === channel.id}
                        <div class="basis-full space-y-3 pt-3" data-test="channel-date-list">
                            {@render dates(channel)}
                        </div>
                    {/if}
                {/snippet}
            </ReorderList>
        {/if}
    </section>
    <InputError message={(page.props.errors as Record<string, string> | undefined)?.active} />
</div>

{#snippet dateValues(id: string, date: PrintDate | null, errors: Record<string, string>)}
    <div class="grid gap-1">
        <Label for={`${id}-label`}>{t('admin.holidays.label')}</Label>
        <Input id={`${id}-label`} name="label" value={date?.label ?? ''} required maxlength={limits.label} autocomplete="off" />
        <InputError message={errors.label} />
    </div>
    <div class="grid gap-1">
        <Label for={`${id}-colour`}>{t('admin.holidays.colour')}</Label>
        <ColourPalette id={`${id}-colour`} name="colour" label={t('admin.holidays.colour')} value={date?.colour ?? ''} />
        <InputError message={errors.colour} />
    </div>
{/snippet}

{#snippet dates(channel: Channel)}
    {#if dating !== 'new'}
        <Button type="button" size="sm" onclick={() => (dating = 'new')} data-test="add-date">
            {t('admin.print_channels.add_dates')}
        </Button>
    {:else}
        <Form
            {...PrintChannelsController.storeDate.form(channel.id)}
            class="space-y-3 rounded-lg border border-border p-3"
            options={{ preserveScroll: true }}
            onSuccess={() => (dating = null)}
        >
            {#snippet children({ errors, processing })}
                <div class="flex flex-wrap items-start gap-3">
                    <div class="grid gap-1">
                        <Label for="new-date-kind">{t('admin.holidays.kind')}</Label>
                        <select id="new-date-kind" name="kind" class={select} required>
                            {#each kinds as kind (kind)}
                                <option value={kind}>{t(`admin.holidays.kind.${kind}`)}</option>
                            {/each}
                        </select>
                        <InputError message={errors.kind} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-date-from">{t('admin.holidays.from')}</Label>
                        <Input id="new-date-from" name="from" type="date" required />
                        <InputError message={errors.from} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-date-until">{t('admin.holidays.until')}</Label>
                        <Input id="new-date-until" name="until" type="date" aria-describedby="new-date-until-hint" />
                        <p id="new-date-until-hint" class="text-xs text-muted-foreground">
                            {t('admin.holidays.until_hint', { days: String(limits.days) })}
                        </p>
                        <InputError message={errors.until} />
                    </div>
                    {@render dateValues('new-date', null, errors)}
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button type="submit" disabled={processing} data-test="save-date">{t('common.save')}</Button>
                    <Button type="button" variant="outline" onclick={() => (dating = null)}>{t('common.cancel')}</Button>
                </div>
            {/snippet}
        </Form>
    {/if}
    {#if channel.dates.length === 0}
        <p class="text-sm text-muted-foreground">{t('admin.print_channels.no_dates')}</p>
    {:else}
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each channel.dates as date (date.id)}
                <li class="space-y-3 p-3" data-test="print-date">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm">
                            <span class="font-medium">{formatDay(date.day, formatting())} · {date.label}</span>
                            <span class="text-muted-foreground"> · {t(`admin.holidays.kind.${date.kind}`)}</span>
                        </p>
                        {#if dating !== date.id}
                            <Button variant="outline" size="sm" onclick={() => (dating = date.id)} data-test="edit-date">
                                {t('common.edit')}<span class="sr-only">: {formatDay(date.day, formatting())} {date.label}</span>
                            </Button>
                        {/if}
                    </div>
                    {#if dating === date.id}
                        <Form
                            {...PrintChannelsController.updateDate.form({ channel: channel.id, date: date.id })}
                            class="space-y-3"
                            options={{ preserveScroll: true }}
                            onSuccess={() => (dating = null)}
                        >
                            {#snippet children({ errors, processing })}
                                <div class="flex flex-wrap items-start gap-3">
                                    {@render dateValues(`date-${date.id}`, date, errors)}
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={processing}>{t('common.save')}</Button>
                                    <Button type="button" variant="outline" onclick={() => (dating = null)}>{t('common.cancel')}</Button>
                                </div>
                            {/snippet}
                        </Form>
                        <Form
                            {...PrintChannelsController.destroyDate.form({ channel: channel.id, date: date.id })}
                            options={{ preserveScroll: true }}
                            onSuccess={() => (dating = null)}
                        >
                            {#snippet children({ processing })}
                                <Button type="submit" variant="ghost" size="sm" disabled={processing} data-test="remove-date">
                                    {t('admin.print_channels.remove_date')}
                                </Button>
                            {/snippet}
                        </Form>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}
{/snippet}

<Dialog open={editing !== null} onOpenChange={(value: boolean) => !value && (editing = null)}>
    <DialogContent class="max-w-xl">
        {#if editing}
            {@const channel = editing.channel}
            <DialogTitle>{channel ? channel.name : t('admin.print_channels.add')}</DialogTitle>
            <Form
                {...channel ? PrintChannelsController.update.form(channel.id) : PrintChannelsController.store.form()}
                class="grid gap-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="channel-name">{t('catalogs.name')}</Label>
                        <Input id="channel-name" name="name" value={channel?.name ?? ''} required maxlength={limits.name} autocomplete="off" />
                        <InputError message={errors.name} />
                    </div>
                    <TranslationFields
                        id="channel-translations"
                        {locales}
                        translations={channel?.translations ?? {}}
                        original={channel?.original ?? ''}
                        maxlength={limits.name}
                        {errors}
                    />
                    <DialogFooter>
                        {#if channel}
                            <Button
                                type="button"
                                variant="ghost"
                                class="text-destructive-foreground sm:mr-auto"
                                onclick={() => setActive(channel)}
                                data-test="toggle-channel"
                            >
                                {channel.active ? t('resources.deactivate') : t('resources.reactivate')}
                            </Button>
                        {/if}
                        <Button type="button" variant="outline" onclick={() => (editing = null)}>{t('common.cancel')}</Button>
                        <Button type="submit" disabled={processing} data-test="save-channel">{t('common.save')}</Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {/if}
    </DialogContent>
</Dialog>

<Dialog open={choosing !== null} onOpenChange={(value: boolean) => !value && (choosing = null)}>
    <DialogContent class="max-w-xl">
        {#if choosing}
            {@const channel = choosing}
            <DialogTitle>{t('admin.print_channels.columns_of', { name: channel.name })}</DialogTitle>
            <Form
                {...PrintChannelsController.columns.form(channel.id)}
                class="grid gap-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (choosing = null)}
            >
                {#snippet children({ errors, processing })}
                    <p class="text-sm text-muted-foreground">{t('admin.print_channels.columns_hint')}</p>
                    <fieldset class="grid max-h-80 gap-1 overflow-y-auto sm:grid-cols-2">
                        <legend class="sr-only">{t('admin.print_channels.columns')}</legend>
                        {#each columnChoices as choice (choice.name)}
                            <label class="flex min-h-6 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    name="columns[]"
                                    value={choice.name}
                                    checked={channel.columns?.includes(choice.name) ?? false}
                                />
                                {choice.label}
                            </label>
                        {/each}
                    </fieldset>
                    <InputError message={errors.columns} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onclick={() => (choosing = null)}>{t('common.cancel')}</Button>
                        <Button type="submit" disabled={processing} data-test="save-columns">{t('common.save')}</Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {/if}
    </DialogContent>
</Dialog>
