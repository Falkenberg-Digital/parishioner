<script lang="ts">
    // The absence layer of a calendar view (ADR-0085 item 15): the staff groups to show, and one row
    // per shown group with the absences that touch the period. An absence that begins before the
    // period or goes on after it says so in text. Until staff groups exist the layer says that none
    // is set up.
    import { router } from '@inertiajs/svelte';
    import type { CalendarQuery } from '@/lib/calendar';
    import { withChanges } from '@/lib/calendar';
    import { formatDate, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';

    type Entry = { absence: number; person: number; name: string; type: string; first: string; last: string };

    let {
        absences,
        first,
        last,
        query,
        address,
    }: {
        absences: {
            offered: { id: number; name: string }[];
            shown: number[];
            rows: { group: number; entries: Entry[] }[];
        };
        first: string;
        last: string;
        query: CalendarQuery;
        address: (query: CalendarQuery) => string;
    } = $props();

    const format = formatting();

    function dateOf(day: string): string {
        return formatDate(Date.parse(`${day}T12:00:00Z`) / 1000, format);
    }

    function toggle(group: number, on: boolean) {
        const chosen = absences.offered.map((offered) => offered.id).filter((id) => (id === group ? on : absences.shown.includes(id)));
        router.visit(address(withChanges(query, { groups: chosen.length === 0 ? 'none' : chosen.join(',') })), { preserveScroll: true });
    }

    function nameOf(group: number): string {
        return absences.offered.find((offered) => offered.id === group)?.name ?? '';
    }

    function period(entry: Entry): string {
        const text = t('calendar.absence.period', { first: dateOf(entry.first), last: dateOf(entry.last) });
        const marks = [...(entry.first < first ? [t('calendar.absence.earlier')] : []), ...(entry.last > last ? [t('calendar.absence.later')] : [])];

        return marks.length === 0 ? text : `${text} (${marks.join(', ')})`;
    }
</script>

<section aria-labelledby="calendar-absences" class="space-y-2" data-test="absences">
    <h2 id="calendar-absences" class="text-base font-medium">{t('calendar.absences')}</h2>
    {#if absences.offered.length === 0}
        <p class="text-sm text-muted-foreground" data-test="absences-none">{t('calendar.absences.none')}</p>
    {:else}
        <fieldset class="flex flex-wrap gap-3 text-sm print:hidden">
            <legend class="sr-only">{t('calendar.absences.groups')}</legend>
            {#each absences.offered as group (group.id)}
                <label class="flex items-center gap-1.5">
                    <input
                        type="checkbox"
                        class="size-4 accent-primary"
                        checked={absences.shown.includes(group.id)}
                        onchange={(event) => toggle(group.id, event.currentTarget.checked)}
                        data-test={`absence-group-${group.id}`}
                    />
                    {group.name}
                </label>
            {/each}
        </fieldset>
        {#each absences.rows as row (row.group)}
            <div class="text-sm" data-test="absence-row">
                <h3 class="font-medium">{nameOf(row.group)}</h3>
                {#if row.entries.length === 0}
                    <p class="text-muted-foreground">{t('calendar.absences.empty')}</p>
                {:else}
                    <ul class="list-inside list-disc">
                        {#each row.entries as entry (entry.absence)}
                            <li>{t('calendar.absence', { name: entry.name, type: entry.type, period: period(entry) })}</li>
                        {/each}
                    </ul>
                {/if}
            </div>
        {/each}
    {/if}
</section>
