<script lang="ts">
    // The controls every calendar view shares (ADR-0085 items 2 to 7 and 14): the view switcher,
    // the list, the parish, the colour rule, cancelled bookings and the kinds of calendar day
    // entry. Each change is a visit to the address with that parameter changed, so the address
    // always holds the whole state.
    import { router } from '@inertiajs/svelte';
    import { Label } from '@/components/ui/label';
    import { Switch } from '@/components/ui/switch';
    import type { CalendarQuery } from '@/lib/calendar';
    import { withChanges } from '@/lib/calendar';
    import { t } from '@/lib/i18n';

    let {
        view,
        views,
        query,
        address,
        lists,
        list,
        parishes,
        parish,
        colours,
        colour,
        cancelled,
        dayKinds,
        days,
        listed = true,
    }: {
        view: string;
        views: string[];
        query: CalendarQuery;
        /** The address of a view with a query. */
        address: (view: string, query: CalendarQuery) => string;
        lists: { value: string; name: string; mark: string | null }[];
        /** The list of the address, or the default the view fell back to. */
        list: string;
        parishes: { value: number; label: string }[];
        parish: number | null;
        /** The colour rules offered; empty when the view shows no list. */
        colours: { name: string; label: string }[];
        colour: string;
        cancelled: boolean;
        dayKinds: string[];
        days: string[];
        /** Whether the controls offer the list; the month view offers it on each of its rows instead. */
        listed?: boolean;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    function change(changes: Record<string, string | null>) {
        router.visit(address(view, withChanges(query, changes)), { preserveScroll: true });
    }

    function toggleDay(kind: string, on: boolean) {
        const chosen = dayKinds.filter((offered) => (offered === kind ? on : days.includes(offered)));
        change({ days: chosen.length === 0 ? 'none' : chosen.join(',') });
    }

    function marked(offered: { name: string; mark: string | null }): string {
        return offered.mark === null ? offered.name : t(`calendar.list.${offered.mark}`, { name: offered.name });
    }
</script>

<div class="flex flex-wrap items-end gap-3 print:hidden" data-test="calendar-controls">
    {#if views.length > 1}
        <nav aria-label={t('calendar.views')} class="flex gap-1">
            {#each views as offered (offered)}
                <a
                    href={address(offered, query)}
                    aria-current={offered === view ? 'page' : undefined}
                    class="rounded-md border border-input px-3 py-1.5 text-sm aria-[current=page]:bg-accent"
                    data-test={`view-${offered}`}>{t(`calendar.view.${offered}`)}</a
                >
            {/each}
        </nav>
    {/if}
    {#if listed}
    <div class="grid gap-1">
        <Label for="calendar-list">{t('calendar.list')}</Label>
        <select id="calendar-list" class={field} value={list} onchange={(event) => change({ list: event.currentTarget.value })} data-test="calendar-list">
            {#each lists as offered (offered.value)}
                <option value={offered.value}>{marked(offered)}</option>
            {/each}
            {#if !lists.some((offered) => offered.value === list)}
                <option value={list}>{t('calendar.list.unknown')}</option>
            {/if}
        </select>
    </div>
    {/if}
    {#if parishes.length > 0}
        <div class="grid gap-1">
            <Label for="calendar-parish">{t('calendar.parish')}</Label>
            <select
                id="calendar-parish"
                class={field}
                value={parish === null ? '' : String(parish)}
                onchange={(event) => change({ parish: event.currentTarget.value })}
                data-test="calendar-parish"
            >
                <option value="">{t('calendar.parish.all')}</option>
                {#each parishes as offered (offered.value)}
                    <option value={String(offered.value)}>{offered.label}</option>
                {/each}
            </select>
        </div>
    {/if}
    {#if colours.length > 0}
        <div class="grid gap-1">
            <Label for="calendar-colour">{t('lists.colour.rule')}</Label>
            <select id="calendar-colour" class={field} value={colour} onchange={(event) => change({ colour: event.currentTarget.value })} data-test="calendar-colour">
                <option value="">{t('calendar.colour.list')}</option>
                {#each colours as offered (offered.name)}
                    <option value={offered.name}>{offered.label}</option>
                {/each}
            </select>
        </div>
    {/if}
    <label class="flex h-9 items-center gap-2 text-sm">
        {t('calendar.cancelled')}
        <Switch checked={cancelled} onclick={() => change({ cancelled: cancelled ? '0' : '1' })} data-test="calendar-cancelled" />
    </label>
    <fieldset class="flex h-9 items-center gap-3 text-sm" data-test="calendar-days">
        <legend class="sr-only">{t('calendar.days')}</legend>
        {#each dayKinds as kind (kind)}
            <label class="flex items-center gap-1.5">
                <input
                    type="checkbox"
                    class="size-4 accent-primary"
                    checked={days.includes(kind)}
                    onchange={(event) => toggleDay(kind, event.currentTarget.checked)}
                    data-test={`calendar-day-${kind}`}
                />
                {t(`calendar.day.${kind}`)}
            </label>
        {/each}
    </fieldset>
</div>
