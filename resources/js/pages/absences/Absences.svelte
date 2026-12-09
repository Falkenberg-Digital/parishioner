<script module lang="ts">
    import { index } from '@/routes/absences';

    export const layout = {
        breadcrumbs: [{ title: 'absences.title', href: index() }],
    };
</script>

<script lang="ts">
    // The absence view (FR-ABS-009 to FR-ABS-012, FR-ABS-017, FR-ABS-018, FR-ABS-029, ADR-0093 item 6):
    // one page for every staff group the reader may read, chosen in the address, as a month calendar
    // with week numbers and calendar day entries, or as a yearly list with a row per member.
    import { Link, page, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Label } from '@/components/ui/label';
    import { SegmentedControl } from '@/components/ui/segmented-control';
    import { absencesAddress, monthGrid, onDay, stepMonth, yearRow } from '@/lib/absences';
    import type { Absence, AbsenceState } from '@/lib/absences';
    import { formatDayRange, formatting, monthName, weekDayShort, weekDays } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { create, edit, file } from '@/routes/absences';

    let {
        state: current,
        today,
        offered,
        shown,
        absences,
        members,
        entries,
        mayRecord,
    }: {
        state: AbsenceState;
        today: string;
        offered: { id: number; name: string; active: boolean }[];
        shown: number[];
        absences: Absence[];
        members: { group: number; people: { id: number; name: string }[] }[];
        entries: Record<string, string[]>;
        mayRecord: boolean;
    } = $props();

    const format = $derived(formatting());
    const visit = (changes: Partial<AbsenceState>): void => router.visit(absencesAddress({ ...current, ...changes }), { preserveScroll: true });
    const here = $derived(page.url);
    const editAddress = (absence: Absence): string => `${edit(absence.id).url}?from=${encodeURIComponent(here)}`;

    function toggleGroup(id: number): void {
        const next = shown.includes(id) ? shown.filter((other) => other !== id) : [...shown, id];
        visit({ groups: next.length === 0 ? 'none' : offered.filter((group) => next.includes(group.id)).map((group) => group.id).join(',') });
    }

    const views = $derived([
        { value: 'month', label: t('absences.view.month') },
        { value: 'year', label: t('absences.view.year') },
    ]);
    const weeks = $derived(monthGrid(current.month, format.weekStart));
    const groupName = (id: number): string => offered.find((group) => group.id === id)?.name ?? '';
    const title = $derived(current.view === 'month' ? monthName(Number(current.month.slice(0, 4)), Number(current.month.slice(5, 7)), format) : current.year);
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead title={t('absences.title')} />

<div class="space-y-6 p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <Heading level={1} title={t('absences.title')} description={t('absences.description')} />
        {#if mayRecord}
            <Button asChild>
                {#snippet children(props)}<Link href={`${create().url}?from=${encodeURIComponent(here)}${shown.length > 0 ? `&group=${shown[0]}` : ''}`} class={props.class} data-test="record-absence">{t('absences.record')}</Link>{/snippet}
            </Button>
        {/if}
    </div>

    {#if offered.length === 0}
        <p class="text-sm text-muted-foreground" data-test="no-group">{t('absences.no_group')}</p>
    {:else}
        <div class="flex flex-wrap items-end gap-4">
            <SegmentedControl label={t('absences.views')} options={views} bind:value={() => current.view, (value) => visit({ view: value as AbsenceState['view'] })} />
            <fieldset class="flex flex-wrap items-center gap-x-4 gap-y-1" data-test="absence-groups">
                <legend class="sr-only">{t('absences.groups')}</legend>
                {#each offered as group (group.id)}
                    <label class="inline-flex min-h-6 items-center gap-2 text-sm">
                        <input type="checkbox" checked={shown.includes(group.id)} onchange={() => toggleGroup(group.id)} />
                        {group.name}{#if !group.active}<span class="text-muted-foreground"> ({t('absences.inactive')})</span>{/if}
                    </label>
                {/each}
            </fieldset>
            {#if current.view === 'month'}
                <label class="inline-flex min-h-6 items-center gap-2 text-sm">
                    <input type="checkbox" checked={current.all} onchange={() => visit({ all: !current.all })} data-test="every-record" />
                    {t('absences.every_record')}
                </label>
            {:else}
                <label class="inline-flex min-h-6 items-center gap-2 text-sm">
                    <input type="checkbox" checked={current.archived} onchange={() => visit({ archived: !current.archived })} data-test="with-archived" />
                    {t('absences.with_archived')}
                </label>
            {/if}
        </div>

        <nav class="flex flex-wrap items-end gap-2" aria-label={t('absences.navigation')}>
            {#if current.view === 'month'}
                <Button type="button" variant="outline" size="sm" onclick={() => visit({ month: stepMonth(current.month, -12) })} aria-label={t('absences.previous_year')}>«</Button>
                <Button type="button" variant="outline" size="sm" onclick={() => visit({ month: stepMonth(current.month, -1) })} aria-label={t('absences.previous_month')}>‹</Button>
                <Button type="button" variant="outline" size="sm" onclick={() => visit({ month: today.slice(0, 7) })}>{t('absences.this_month')}</Button>
                <Button type="button" variant="outline" size="sm" onclick={() => visit({ month: stepMonth(current.month, 1) })} aria-label={t('absences.next_month')}>›</Button>
                <Button type="button" variant="outline" size="sm" onclick={() => visit({ month: stepMonth(current.month, 12) })} aria-label={t('absences.next_year')}>»</Button>
                <div class="grid gap-1">
                    <Label for="absence-month">{t('absences.month')}</Label>
                    <input id="absence-month" type="month" class={field} value={current.month} onchange={(event) => { const value = event.currentTarget.value; if (value !== '') visit({ month: value }); }} />
                </div>
            {:else}
                <Button type="button" variant="outline" size="sm" onclick={() => visit({ year: String(Number(current.year) - 1) })} aria-label={t('absences.previous_year')}>‹</Button>
                <Button type="button" variant="outline" size="sm" onclick={() => visit({ year: today.slice(0, 4) })}>{t('absences.this_year')}</Button>
                <Button type="button" variant="outline" size="sm" onclick={() => visit({ year: String(Number(current.year) + 1) })} aria-label={t('absences.next_year')}>›</Button>
                <div class="grid gap-1">
                    <Label for="absence-year">{t('absences.year')}</Label>
                    <input id="absence-year" type="number" min="1900" max="2999" class={`${field} w-28`} value={current.year} onchange={(event) => { const value = event.currentTarget.value; if (/^\d{4}$/.test(value)) visit({ year: value }); }} />
                </div>
            {/if}
        </nav>

        <h2 class="text-lg font-medium" data-test="absence-period">{title}</h2>

        {#if shown.length > 0}
            <!-- The absences of each shown group for the shown month or year as a file (FR-ABS-025). -->
            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm print:hidden" data-test="absence-export">
                <span class="text-muted-foreground">{t('absences.export.heading')}:</span>
                {#each shown as group (group)}
                    {#each [['pdf', 'PDF'], ['csv', 'CSV']] as [kind, label] (kind)}
                        <a href={file({ query: { group, format: kind, ...(current.view === 'month' ? { month: current.month } : { year: current.year }) } }).url} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test={`absence-export-${group}-${kind}`}>{t('absences.export.link', { group: groupName(group), format: label })}</a>
                    {/each}
                {/each}
            </p>
        {/if}

        {#if shown.length === 0}
            <p class="text-sm text-muted-foreground">{t('absences.none_chosen')}</p>
        {:else if current.view === 'month'}
            <div class="overflow-x-auto">
                <table class="w-full min-w-3xl table-fixed border-collapse text-sm" data-test="absence-month">
                    <thead>
                        <tr>
                            <th scope="col" class="w-14 border p-1 text-start font-medium">{t('absences.week')}</th>
                            {#each weekDays(format) as day (day)}
                                <th scope="col" class="border p-1 text-start font-medium">{weekDayShort(day, format)}</th>
                            {/each}
                        </tr>
                    </thead>
                    <tbody>
                        {#each weeks as week (week.days[0].date)}
                            <tr>
                                <th scope="row" class="border p-1 text-start align-top font-normal text-muted-foreground">{week.week}</th>
                                {#each week.days as day (day.date)}
                                    <td class={['h-20 border p-1 align-top', !day.inMonth && 'bg-muted/40 text-muted-foreground', day.date === today && 'ring-2 ring-inset ring-primary']} data-date={day.date} data-test="absence-day">
                                        <div class="font-medium">{Number(day.date.slice(8, 10))}</div>
                                        {#each entries[day.date] ?? [] as label (label)}
                                            <div class="text-xs text-muted-foreground">{label}</div>
                                        {/each}
                                        <ul class="space-y-0.5">
                                            {#each onDay(absences, day.date, current.all) as entry (entry.key)}
                                                {@const kept = entry.absences.find((absence) => absence.keeps)}
                                                <li data-test="absence-entry">
                                                    {#if kept}
                                                        <Link href={editAddress(kept)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{entry.name}</Link>
                                                    {:else}
                                                        {entry.name}
                                                    {/if}
                                                    <span class="text-muted-foreground">· {entry.types.join(', ')}</span>
                                                    {#if current.all && shown.length > 1}<span class="text-muted-foreground"> · {groupName(entry.absences[0].group)}</span>{/if}
                                                </li>
                                            {/each}
                                        </ul>
                                    </td>
                                {/each}
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {:else}
            {#each members as group (group.group)}
                <section class="space-y-2" data-test="absence-year">
                    <h3 class="text-base font-medium">{groupName(group.group)}</h3>
                    {#if group.people.length === 0}
                        <p class="text-sm text-muted-foreground">{t('absences.no_members')}</p>
                    {:else}
                        <table class="w-full border-collapse text-sm">
                            <thead>
                                <tr>
                                    <th scope="col" class="w-56 border-b py-2 pr-4 text-start font-medium">{t('absences.person')}</th>
                                    <th scope="col" class="border-b py-2 text-start font-medium">{t('absences.title')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each group.people as person (person.id)}
                                    <tr class="border-b" data-test="absence-row">
                                        <th scope="row" class="py-2 pr-4 text-start align-top font-normal">{person.name}</th>
                                        <td class="py-2">
                                            {#each yearRow(absences, group.group, person.id, current.year) as row (row.type)}
                                                <div>
                                                    <span class="font-medium">{row.type}:</span>
                                                    {#each row.ranges as range, index (index)}
                                                        {index > 0 ? ', ' : ' '}{formatDayRange(range[0], range[1], format)}
                                                    {/each}
                                                    {#each row.absences.filter((absence) => absence.keeps) as absence (absence.id)}
                                                        <Link href={editAddress(absence)} class="ms-2 inline-flex min-h-6 min-w-6 items-center text-xs underline underline-offset-4">{t('common.edit')}<span class="sr-only"> {person.name}, {row.type}</span></Link>
                                                    {/each}
                                                </div>
                                            {/each}
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    {/if}
                </section>
            {/each}
        {/if}
    {/if}
</div>
