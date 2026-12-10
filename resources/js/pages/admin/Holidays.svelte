<script module lang="ts">
    import { index } from '@/routes/admin/holidays';

    export const layout = {
        breadcrumbs: [{ title: 'admin.holidays.title', href: index() }],
    };
</script>

<script lang="ts">
    // The tenant's public holidays and school holidays (ADR-0067 item 2): a read-only list by date
    // and one form at a time, for new holidays or for the one being edited.
    import { Form } from '@inertiajs/svelte';
    import HolidaysController from '@/actions/App/Adapters/Http/Administration/HolidaysController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { ColourPalette } from '@/components/ui/colour-palette';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { formatDay } from '@/lib/series';

    type Holiday = {
        id: number;
        kind: string;
        day: string;
        label: string;
        colour: string | null;
        parish: number | null;
        parishName: string | null;
    };

    let {
        holidays,
        parishes,
        kinds,
        limits,
    }: {
        holidays: Holiday[];
        parishes: { id: number; name: string }[];
        kinds: string[];
        limits: { label: number; days: number };
    } = $props();

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    /** The one thing being edited: a holiday, new holidays, or nothing. */
    let editing = $state<number | 'new' | null>(null);
</script>

{#snippet values(id: string, holiday: Holiday | null, errors: Record<string, string>)}
    <div class="grid gap-1">
        <Label for={`${id}-label`}>{t('admin.holidays.label')}</Label>
        <Input
            id={`${id}-label`}
            name="label"
            value={holiday?.label ?? ''}
            required
            maxlength={limits.label}
            autocomplete="off"
        />
        <InputError message={errors.label} />
    </div>
    <div class="grid gap-1">
        <Label for={`${id}-parish`}>{t('admin.holidays.parish')}</Label>
        <select id={`${id}-parish`} name="parish" class={select} value={holiday?.parish ?? ''}>
            <option value="">{t('admin.holidays.whole_tenant')}</option>
            {#each parishes as parish (parish.id)}
                <option value={parish.id}>{parish.name}</option>
            {/each}
        </select>
        <InputError message={errors.parish} />
    </div>
    <div class="grid gap-1">
        <Label for={`${id}-colour`}>{t('admin.holidays.colour')}</Label>
        <ColourPalette id={`${id}-colour`} name="colour" label={t('admin.holidays.colour')} value={holiday?.colour ?? ''} />
        <InputError message={errors.colour} />
    </div>
{/snippet}

<AppHead title={t('admin.holidays.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <Heading
            level={1}
            title={t('admin.holidays.title')}
            description={t('admin.holidays.description')}
        />
        {#if editing !== 'new'}
            <Button onclick={() => (editing = 'new')} data-test="add-holiday">
                {t('admin.holidays.add')}
            </Button>
        {/if}
    </div>

    {#if editing === 'new'}
        <Form
            {...HolidaysController.store.form()}
            class="space-y-4 rounded-lg border border-border p-4"
            onSuccess={() => (editing = null)}
        >
            {#snippet children({ errors, processing })}
                <h2 class="text-base font-medium">{t('admin.holidays.add')}</h2>
                <div class="flex flex-wrap items-start gap-3">
                    <div class="grid gap-1">
                        <Label for="new-holiday-kind">{t('admin.holidays.kind')}</Label>
                        <select id="new-holiday-kind" name="kind" class={select} required>
                            {#each kinds as kind (kind)}
                                <option value={kind}>{t(`admin.holidays.kind.${kind}`)}</option>
                            {/each}
                        </select>
                        <InputError message={errors.kind} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-holiday-from">{t('admin.holidays.from')}</Label>
                        <Input id="new-holiday-from" name="from" type="date" required />
                        <InputError message={errors.from} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-holiday-until">{t('admin.holidays.until')}</Label>
                        <Input
                            id="new-holiday-until"
                            name="until"
                            type="date"
                            aria-describedby="new-holiday-until-hint"
                        />
                        <p id="new-holiday-until-hint" class="text-xs text-muted-foreground">
                            {t('admin.holidays.until_hint', { days: String(limits.days) })}
                        </p>
                        <InputError message={errors.until} />
                    </div>
                </div>
                <div class="flex flex-wrap items-start gap-3">
                    {@render values('new-holiday', null, errors)}
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button type="submit" disabled={processing} data-test="save-holiday">
                        {t('common.save')}
                    </Button>
                    <Button type="button" variant="outline" onclick={() => (editing = null)}>
                        {t('common.cancel')}
                    </Button>
                </div>
            {/snippet}
        </Form>
    {/if}

    {#if holidays.length === 0}
        <p class="text-sm text-muted-foreground">{t('admin.holidays.none')}</p>
    {:else}
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each holidays as holiday (holiday.id)}
                <li class="space-y-4 p-4" data-test="holiday">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-medium">
                                {formatDay(holiday.day, formatting())} · {holiday.label}
                            </p>
                            <p class="flex flex-wrap items-center gap-x-1.5 text-sm text-muted-foreground">
                                <span>{t(`admin.holidays.kind.${holiday.kind}`)}</span>
                                <span aria-hidden="true">·</span>
                                <span>{holiday.parishName ?? t('admin.holidays.whole_tenant')}</span>
                                {#if holiday.colour !== null}
                                    <!-- The colour as a dot; its value stays readable for screen readers. -->
                                    <span aria-hidden="true">·</span>
                                    <span aria-hidden="true" class="size-3 rounded-full border border-border" style:background-color={holiday.colour} data-test="holiday-colour"></span>
                                    <span class="sr-only">{t('admin.holidays.colour')}: {holiday.colour}</span>
                                {/if}
                            </p>
                        </div>
                        {#if editing !== holiday.id}
                            <Button
                                variant="outline"
                                size="sm"
                                onclick={() => (editing = holiday.id)}
                                data-test="edit-holiday"
                            >
                                {t('common.edit')}
                                <span class="sr-only">
                                    : {formatDay(holiday.day, formatting())} {holiday.label}
                                </span>
                            </Button>
                        {/if}
                    </div>
                    {#if editing === holiday.id}
                        <Form
                            {...HolidaysController.update.form(holiday.id)}
                            class="space-y-4"
                            options={{ preserveScroll: true }}
                            onSuccess={() => (editing = null)}
                        >
                            {#snippet children({ errors, processing })}
                                <div class="flex flex-wrap items-start gap-3">
                                    {@render values(`holiday-${holiday.id}`, holiday, errors)}
                                </div>
                                <div class="flex flex-wrap gap-2">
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
                        <Form
                            {...HolidaysController.destroy.form(holiday.id)}
                            options={{ preserveScroll: true }}
                            onSuccess={() => (editing = null)}
                        >
                            {#snippet children({ processing })}
                                <Button
                                    type="submit"
                                    variant="ghost"
                                    size="sm"
                                    disabled={processing}
                                    data-test="remove-holiday"
                                >
                                    {t('admin.holidays.remove')}
                                </Button>
                            {/snippet}
                        </Form>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}
</div>
