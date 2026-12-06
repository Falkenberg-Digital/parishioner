<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import SeriesController from '@/actions/App/Adapters/Http/Bookings/SeriesController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { formatDay, sortDates } from '@/lib/series';

    type Source = { id: number; title: string; start: number; end: number; date: string };

    let {
        source,
        interval,
        last,
        dates,
        skip,
        skipped,
        problem,
        limits,
    }: {
        source: Source;
        interval: number;
        last: string | null;
        dates: string[] | null;
        skip: { public: boolean; school: boolean };
        skipped: { date: string; holidays: string[] }[];
        problem: { field: string; message: string } | null;
        limits: { interval: number; dates: number };
    } = $props();

    // The list the user edits before generation (FR-SER-009); it starts from the calculated dates.
    let next = 0;
    let list = $state(untrack(() => (dates ?? []).map((date) => ({ date, row: next++ }))));
    let added = $state('');
    // The dates of the rule the user took out, reported as removed by the user (FR-SER-021).
    const removed = $derived((dates ?? []).filter((date) => !list.some((entry) => entry.date === date)));

    function add(): void {
        if (added !== '' && !list.some((entry) => entry.date === added)) {
            list = [...list, { date: added, row: next++ }];
        }
        added = '';
    }

    function sort(): void {
        const order = sortDates(list.map((entry) => entry.date));
        list = order.map((date) => list.find((entry) => entry.date === date)!);
    }

    const shown = (date: string): string => formatDay(date, formatting());
</script>

<AppHead title={t('series.create')} />

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} title={t('series.create')} description={t('series.create_hint')} />

    <p class="text-sm">
        <span class="font-medium">{source.title}</span>,
        {formatDateTime(source.start, formatting())}
    </p>

    <Form {...SeriesController.create.form(source.id)} class="space-y-4" data-test="series-rule">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="series-interval">{t('series.field.interval')}</Label>
                <Input id="series-interval" name="interval" type="number" min="1" max={limits.interval} value={String(interval)} required />
                <InputError message={problem?.field === 'interval' ? problem.message : undefined} />
            </div>
            <div class="grid gap-2">
                <Label for="series-last">{t('series.field.last')}</Label>
                <Input id="series-last" name="last" type="date" min={source.date} value={last ?? ''} required />
                <InputError message={problem?.field === 'last' ? problem.message : undefined} />
            </div>
        </div>
        <InputError message={problem?.field === 'series' ? problem.message : undefined} />
        <p class="text-sm text-muted-foreground">{t('series.rule_hint', { dates: String(limits.dates) })}</p>
        <fieldset class="space-y-1">
            <legend class="text-sm font-medium">{t('series.skip.legend')}</legend>
            <label class="flex min-h-6 items-center gap-2 text-sm">
                <input type="checkbox" name="skip_public_holidays" value="1" checked={skip.public} />
                {t('series.skip.public')}
            </label>
            <label class="flex min-h-6 items-center gap-2 text-sm">
                <input type="checkbox" name="skip_school_holidays" value="1" checked={skip.school} />
                {t('series.skip.school')}
            </label>
            <p class="text-sm text-muted-foreground">{t('series.skip.hint')}</p>
        </fieldset>
        <Button type="submit" variant="secondary" data-test="calculate-series">{t('series.calculate')}</Button>
    </Form>

    {#if dates !== null}
        <Form {...SeriesController.store.form(source.id)} class="space-y-4" data-test="series-dates">
            {#snippet children({ errors, processing })}
                <input type="hidden" name="interval" value={interval} />
                <input type="hidden" name="last" value={last} />
                <input type="hidden" name="skip_public_holidays" value={skip.public ? '1' : '0'} />
                <input type="hidden" name="skip_school_holidays" value={skip.school ? '1' : '0'} />
                <h2 class="text-base font-medium">{t('series.dates', { count: String(list.length) })}</h2>
                <ol class="space-y-2">
                    {#each list as entry, position (entry.row)}
                        <li class="flex flex-wrap items-center gap-2" data-test="series-date">
                            <Label for={`series-date-${entry.row}`} class="sr-only">{t('series.date_label', { position: String(position + 1) })}</Label>
                            <Input id={`series-date-${entry.row}`} name="dates[]" type="date" bind:value={entry.date} class="w-auto" required />
                            <span class="text-sm text-muted-foreground">{shown(entry.date)}</span>
                            <Button
                                type="button"
                                variant="secondary"
                                onclick={() => (list = list.filter((other) => other.row !== entry.row))}
                                data-test="remove-date"
                            >
                                {t('series.remove')}
                                <span class="sr-only">{shown(entry.date)}</span>
                            </Button>
                        </li>
                    {/each}
                </ol>
                <InputError message={errors.dates} />

                <div class="flex flex-wrap items-end gap-2">
                    <div class="grid gap-2">
                        <Label for="series-add">{t('series.add_date')}</Label>
                        <Input id="series-add" type="date" bind:value={added} class="w-auto" />
                    </div>
                    <Button type="button" variant="secondary" onclick={add} data-test="add-date">{t('series.add')}</Button>
                    <Button type="button" variant="secondary" onclick={sort} data-test="sort-dates">{t('series.sort')}</Button>
                </div>

                {#if skipped.length > 0}
                    <div class="space-y-1 text-sm" data-test="series-skipped">
                        <p class="font-medium">{t('series.skipped_title')}</p>
                        <ul class="list-disc pl-5">
                            {#each skipped as entry (entry.date)}
                                <li>
                                    {shown(entry.date)}: {entry.holidays.join(', ')}
                                    {#if list.some((other) => other.date === entry.date)}
                                        ({t('series.skipped_readded')})
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    </div>
                {/if}

                {#if removed.length > 0}
                    <div class="space-y-1 text-sm" data-test="series-removed">
                        <p class="font-medium">{t('series.removed_title')}</p>
                        <ul class="list-disc pl-5">
                            {#each removed as date (date)}
                                <li>{shown(date)}: {t('series.outcome.removed')}</li>
                            {/each}
                        </ul>
                    </div>
                {/if}

                <p class="text-sm text-muted-foreground">{t('series.generate_hint')}</p>
                <Button type="submit" disabled={processing || list.length === 0} data-test="generate-series">
                    {t('series.generate', { count: String(list.length) })}
                </Button>
            {/snippet}
        </Form>
    {/if}
</div>
