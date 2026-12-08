<script module lang="ts">
    import { index } from '@/routes/absences';

    export const layout = {
        breadcrumbs: [{ title: 'absences.title', href: index() }],
    };
</script>

<script lang="ts">
    // Records, changes or withdraws one absence (FR-ABS-001, FR-ABS-008, FR-ABS-019 to FR-ABS-023,
    // FR-ABS-030, ADR-0093 items 3 and 4): one staff group, one member of it, one type and one or more
    // ranges of whole days. In a group the reader does not keep, only their own person is offered.
    import { Form, Link, page, router } from '@inertiajs/svelte';
    import AbsencesController from '@/actions/App/Adapters/Http/Absences/AbsencesController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Label } from '@/components/ui/label';
    import type { Absence } from '@/lib/absences';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';

    type Stored = Absence & { recordedBy: string; recordedAt: string; changedBy: string; changedAt: string };

    let {
        absence,
        groups,
        members,
        types,
        group: initialGroup,
        person: own,
        limits,
    }: {
        absence: Stored | null;
        groups: { id: number; name: string }[];
        members: { group: number; people: { id: number; name: string }[] }[];
        types: { id: number; name: string }[];
        group: number;
        person: number | null;
        limits: { ranges: number };
    } = $props();

    let group = $state(0);
    let person = $state(0);
    let ranges = $state<{ key: number; first: string; last: string }[]>([]);
    let next = 0;
    $effect.pre(() => {
        group = absence?.group ?? initialGroup;
        const choices = members.find((entry) => entry.group === group)?.people ?? [];
        person = absence?.person ?? (choices.some((entry) => entry.id === own) ? (own ?? 0) : (choices[0]?.id ?? 0));
        ranges = (absence?.ranges ?? [['', '']]).map(([first, last]) => ({ key: next++, first, last }));
    });
    const people = $derived(members.find((entry) => entry.group === group)?.people ?? []);
    const from = $derived(new URLSearchParams(page.url.split('?')[1] ?? '').get('from') ?? '');
    const back = $derived(from.startsWith('/absences?') ? from : '/absences');
    const format = $derived(formatting());
    const seconds = (stamp: string): number => Date.parse(`${stamp.replace(' ', 'T')}Z`) / 1000;

    function chooseGroup(value: number): void {
        group = value;
        const choices = members.find((entry) => entry.group === value)?.people ?? [];
        if (!choices.some((entry) => entry.id === person)) {
            person = choices[0]?.id ?? 0;
        }
    }
    function withdraw(): void {
        if (absence !== null) {
            router.delete(AbsencesController.destroy.url(absence.id), { data: { from } });
        }
    }
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const title = $derived(absence === null ? t('absences.record') : t('absences.edit'));
</script>

<AppHead title={title} />

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} title={title} description={t('absences.form_description')} />

    <Form {...(absence === null ? AbsencesController.store.form() : AbsencesController.update.form(absence.id))} class="space-y-5" data-test="absence-form">
        {#snippet children({ errors, processing })}
            <input type="hidden" name="from" value={from} />
            <div class="grid gap-1 sm:max-w-sm">
                <Label for="absence-group">{t('absences.group')}</Label>
                <select id="absence-group" name="group" class={field} value={String(group)} onchange={(event) => chooseGroup(Number(event.currentTarget.value))}>
                    {#each groups as choice (choice.id)}
                        <option value={String(choice.id)}>{choice.name}</option>
                    {/each}
                </select>
                <InputError message={errors.group} />
            </div>
            <div class="grid gap-1 sm:max-w-sm">
                <Label for="absence-person">{t('absences.person')}</Label>
                <select id="absence-person" name="person" class={field} value={String(person)} onchange={(event) => (person = Number(event.currentTarget.value))}>
                    {#each people as choice (choice.id)}
                        <option value={String(choice.id)}>{choice.name}</option>
                    {/each}
                </select>
                <InputError message={errors.person} />
            </div>
            <div class="grid gap-1 sm:max-w-sm">
                <Label for="absence-type">{t('absences.type')}</Label>
                <select id="absence-type" name="type" class={field} value={absence === null ? undefined : String(absence.type)}>
                    {#each types as choice (choice.id)}
                        <option value={String(choice.id)}>{choice.name}</option>
                    {/each}
                </select>
                <InputError message={errors.type} />
            </div>
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium">{t('absences.ranges')}</legend>
                {#each ranges as range, index (range.key)}
                    <div class="flex flex-wrap items-end gap-2" data-test="absence-range">
                        <div class="grid gap-1">
                            <Label for={`range-first-${range.key}`}>{t('absences.first_day')}</Label>
                            <input id={`range-first-${range.key}`} type="date" name={`ranges[${index}][first]`} class={field} required bind:value={range.first} onchange={() => { if (range.last === '' || range.last < range.first) range.last = range.first; }} />
                        </div>
                        <div class="grid gap-1">
                            <Label for={`range-last-${range.key}`}>{t('absences.last_day')}</Label>
                            <input id={`range-last-${range.key}`} type="date" name={`ranges[${index}][last]`} class={field} required bind:value={range.last} />
                        </div>
                        {#if ranges.length > 1}
                            <Button type="button" variant="ghost" size="sm" onclick={() => (ranges = ranges.filter((other) => other.key !== range.key))}>{t('absences.remove_range')}<span class="sr-only"> {index + 1}</span></Button>
                        {/if}
                        <InputError message={errors[`ranges.${index}`] ?? errors[`ranges.${index}.first`] ?? errors[`ranges.${index}.last`]} />
                    </div>
                {/each}
                {#if ranges.length < limits.ranges}
                    <Button type="button" variant="outline" size="sm" onclick={() => (ranges = [...ranges, { key: next++, first: '', last: '' }])} data-test="add-range">{t('absences.add_range')}</Button>
                {/if}
                <InputError message={errors.ranges} />
            </fieldset>
            {#if absence !== null}
                <p class="text-sm text-muted-foreground" data-test="absence-record">
                    {t('absences.recorded_by', { who: absence.recordedBy, when: formatDateTime(seconds(absence.recordedAt), format) })}
                    {#if absence.changedAt !== absence.recordedAt}· {t('absences.changed_by', { who: absence.changedBy, when: formatDateTime(seconds(absence.changedAt), format) })}{/if}
                </p>
            {/if}
            <div class="flex flex-wrap gap-2">
                <Button type="submit" disabled={processing} data-test="save-absence">{t('common.save')}</Button>
                <Button variant="outline" asChild>
                    {#snippet children(props)}<Link href={back} class={props.class}>{t('common.cancel')}</Link>{/snippet}
                </Button>
                {#if absence !== null}
                    <Button type="button" variant="destructive" onclick={withdraw} data-test="withdraw-absence">{t('absences.withdraw')}</Button>
                {/if}
            </div>
        {/snippet}
    </Form>
</div>
