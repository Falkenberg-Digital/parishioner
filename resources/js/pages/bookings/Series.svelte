<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, Link } from '@inertiajs/svelte';
    import SeriesController from '@/actions/App/Adapters/Http/Bookings/SeriesController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { approvalState, bookingState } from '@/lib/bookings';
    import { formatDate, formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { formatDay } from '@/lib/series';
    import { show } from '@/routes/bookings';

    type DateRow = { date: string; outcome: string; booking: number | null; reasons: string[]; blockers: number[] };
    type Occurrence = {
        id: number;
        title: string;
        start: number;
        status: string | null;
        rooms: string[];
        roomApproval: string;
        equipmentApproval: string;
        seriesDate: string | null;
        exception: boolean;
    };

    let {
        series,
        dates,
        occurrences,
        titles,
        mayExtend,
        future,
    }: {
        series: { id: number; interval: number; last: string; origin: { id: number; title: string } | null; generatedAt: number; skipPublic: boolean; skipSchool: boolean };
        dates: DateRow[];
        occurrences: Occurrence[];
        titles: Record<number, string>;
        mayExtend: boolean;
        future: { count: number; first: number | null };
    } = $props();

    const title = $derived(series.origin?.title ?? t('series.title'));
    // Which holidays the rule skips, as text (FR-SER-007 criterion 1).
    const skips = $derived(
        series.skipPublic ? (series.skipSchool ? 'both' : 'public') : series.skipSchool ? 'school' : 'none',
    );
</script>

<AppHead title={title} />

<div class="max-w-5xl space-y-8 p-4">
    <Heading level={1} {title} description={t('series.rule', { interval: String(series.interval), last: formatDay(series.last, formatting()) })} />

    {#if series.origin !== null}
        <p class="text-sm">
            {t('series.origin')}
            <Link href={show(series.origin.id)} class="underline underline-offset-4">{series.origin.title}</Link>
        </p>
    {/if}
    <p class="text-sm text-muted-foreground" data-test="series-skips">
        {t(`series.skips.${skips}`)}
    </p>

    <section aria-labelledby="occurrences-heading" class="space-y-2">
        <h2 id="occurrences-heading" class="text-base font-medium">{t('series.occurrences', { count: String(occurrences.length) })}</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{t('series.occurrences', { count: String(occurrences.length) })}</caption>
                <thead class="border-b border-border">
                    <tr>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.start')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.title')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.state')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.rooms')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.approval.group.rooms')}</th>
                        <th scope="col" class="py-2 font-medium">{t('bookings.approval.group.equipment')}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each occurrences as occurrence (occurrence.id)}
                        {@const state = bookingState({ status: occurrence.status, rentalStatus: null }, t)}
                        <tr data-test="series-occurrence">
                            <td class="py-2 pr-4 align-top whitespace-nowrap">
                                {formatDateTime(occurrence.start, formatting())}
                                {#if occurrence.exception && occurrence.seriesDate !== null}
                                    <p class="text-muted-foreground" data-test="series-exception">
                                        {t('series.exception', { date: formatDay(occurrence.seriesDate, formatting()) })}
                                    </p>
                                {/if}
                            </td>
                            <td class="py-2 pr-4 align-top">
                                <Link href={show(occurrence.id)} class="font-medium underline underline-offset-4">{occurrence.title}</Link>
                            </td>
                            <td class="py-2 pr-4 align-top">
                                {#if state !== null}
                                    <StatusBadge label={state.text} tone={state.tone} />
                                {/if}
                            </td>
                            <td class="py-2 pr-4 align-top font-mono">{occurrence.rooms.join(', ')}</td>
                            {#each [occurrence.roomApproval, occurrence.equipmentApproval] as approval, index (index)}
                                {@const shown = approvalState(approval)}
                                <td class="py-2 pr-4 align-top">
                                    <StatusBadge label={t(shown.label)} tone={shown.tone} />
                                </td>
                            {/each}
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    </section>

    <section aria-labelledby="report-heading" class="space-y-2">
        <h2 id="report-heading" class="text-base font-medium">{t('series.report')}</h2>
        <ul class="space-y-2 text-sm">
            {#each dates as row (row.date)}
                <li data-test="series-report-date">
                    <span class="font-medium">{formatDay(row.date, formatting())}</span>:
                    {t(`series.outcome.${row.outcome}`)}
                    {#if row.booking !== null}
                        <Link href={show(row.booking)} class="underline underline-offset-4">{t('series.open_occurrence')}</Link>
                    {/if}
                    {#if row.reasons.length > 0}
                        <ul class="list-disc pl-5 text-muted-foreground">
                            {#each row.reasons as reason, index (index)}
                                <li>{reason}</li>
                            {/each}
                        </ul>
                    {/if}
                    {#each row.blockers as blocker (blocker)}
                        <Link href={show(blocker)} class="mr-2 underline underline-offset-4">{titles[blocker] ?? blocker}</Link>
                    {/each}
                </li>
            {/each}
        </ul>
    </section>

    {#if mayExtend}
        <section aria-labelledby="extend-heading" class="space-y-2">
            <h2 id="extend-heading" class="text-base font-medium">{t('series.extend')}</h2>
            <Form {...SeriesController.extend.form(series.id)} class="flex flex-wrap items-end gap-2" data-test="series-extend">
                {#snippet children({ errors, processing })}
                    <div class="grid gap-2">
                        <Label for="series-extend-date">{t('series.add_date')}</Label>
                        <Input id="series-extend-date" name="dates[]" type="date" class="w-auto" required />
                        <InputError message={errors.dates} />
                    </div>
                    <Button type="submit" variant="secondary" disabled={processing}>{t('series.add')}</Button>
                {/snippet}
            </Form>
        </section>
    {/if}

    {#if future.count > 0 && future.first !== null}
        <section aria-labelledby="cancel-heading" class="space-y-2">
            <h2 id="cancel-heading" class="text-base font-medium">{t('series.cancel_title')}</h2>
            <Form {...SeriesController.cancel.form(series.id)} class="space-y-2" data-test="series-cancel">
                {#snippet children({ errors, processing })}
                    <label class="flex min-h-9 items-center gap-2 text-sm">
                        <input type="checkbox" name="confirm" value="1" class="size-4" />
                        {t('series.cancel_confirm', { count: String(future.count), date: formatDate(future.first ?? 0, formatting()) })}
                    </label>
                    <InputError message={errors.confirm} />
                    <Button type="submit" variant="destructive" disabled={processing}>{t('series.cancel')}</Button>
                {/snippet}
            </Form>
        </section>
    {/if}
</div>
