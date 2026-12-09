<script lang="ts">
    // The second row of a calendar view (ADR-0085 item 22): the view switcher, the list and the
    // parish, the options of the view in one menu (the kinds of calendar day entry, cancelled
    // bookings, the view's own switches and the colour rule), and printing. Each change is a visit to
    // the address with that parameter changed, so the address always holds the whole state.
    import { router } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import CalendarMenu from '@/components/calendar/CalendarMenu.svelte';
    import { Switch } from '@/components/ui/switch';
    import type { CalendarQuery } from '@/lib/calendar';
    import { withChanges } from '@/lib/calendar';
    import { t } from '@/lib/i18n';
    import { file, overview } from '@/routes/calendar';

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
        options,
        actions,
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
        /** Whether the row offers the list; the month view offers it on each of its rows instead. */
        listed?: boolean;
        /** The view's own switches, at the end of the options menu. */
        options?: Snippet;
        /** The view's own controls, before printing. */
        actions?: Snippet;
    } = $props();

    const field = 'h-8 rounded-md border border-input bg-background px-2 text-sm';
    const formats = ['pdf', 'csv', 'csv_spreadsheet', 'xlsx'];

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

<div class="flex flex-wrap items-center gap-2 print:hidden" data-test="calendar-controls">
    {#if views.length > 1}
        <nav aria-label={t('calendar.views')} class="inline-flex rounded-lg bg-muted p-0.5">
            {#each views as offered (offered)}
                <a
                    href={address(offered, query)}
                    aria-current={offered === view ? 'page' : undefined}
                    class="inline-flex h-7 items-center rounded-md px-2.5 text-sm text-muted-foreground hover:text-foreground aria-[current=page]:bg-background aria-[current=page]:text-foreground aria-[current=page]:shadow-xs"
                    data-test={`view-${offered}`}>{t(`calendar.view.${offered}`)}</a
                >
            {/each}
        </nav>
    {/if}
    {#if listed}
        <select aria-label={t('calendar.list')} class={`${field} max-w-64`} value={list} onchange={(event) => change({ list: event.currentTarget.value })} data-test="calendar-list">
            {#each lists as offered (offered.value)}
                <option value={offered.value}>{marked(offered)}</option>
            {/each}
            {#if !lists.some((offered) => offered.value === list)}
                <option value={list}>{t('calendar.list.unknown')}</option>
            {/if}
        </select>
    {/if}
    {#if parishes.length > 0}
        <select
            aria-label={t('calendar.parish')}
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
    {/if}
    <CalendarMenu label={t('calendar.options')} test="calendar-options">
        <fieldset class="grid gap-2" data-test="calendar-days">
            <legend class="sr-only">{t('calendar.days')}</legend>
            {#each dayKinds as kind (kind)}
                <label class="flex items-center gap-2">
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
        <label class="flex items-center justify-between gap-3">
            {t('calendar.cancelled')}
            <Switch checked={cancelled} onclick={() => change({ cancelled: cancelled ? '0' : '1' })} data-test="calendar-cancelled" />
        </label>
        {@render options?.()}
        {#if colours.length > 0}
            <label class="grid gap-1">
                {t('lists.colour.rule')}
                <select class={field} value={colour} onchange={(event) => change({ colour: event.currentTarget.value })} data-test="calendar-colour">
                    <option value="">{t('calendar.colour.list')}</option>
                    {#each colours as offered (offered.name)}
                        <option value={offered.name}>{offered.label}</option>
                    {/each}
                </select>
            </label>
        {/if}
    </CalendarMenu>
    <div class="ml-auto flex flex-wrap items-center gap-2">
        {@render actions?.()}
        <!-- The displayed period as a file, and the year view as one PDF page (FR-CAL-062, INT-EXP-016). -->
        <CalendarMenu label={t('calendar.export.title')} align="end" test="calendar-export">
            <ul class="grid gap-1">
                <li>
                    <a href={file({ query: { ...query, view } }).url} class="block rounded px-1 py-0.5 hover:bg-accent" data-test="calendar-export-profile">{t('calendar.export.profile')}</a>
                </li>
                {#each formats as format (format)}
                    <li>
                        <a href={file({ query: { ...query, view, format } }).url} class="block rounded px-1 py-0.5 hover:bg-accent" data-test={`calendar-export-${format}`}
                            >{t('calendar.export.period', { format: t(`exports.formats.${format}`) })}</a
                        >
                    </li>
                {/each}
                {#if view === 'year'}
                    <li>
                        <a href={overview({ query }).url} class="block rounded px-1 py-0.5 hover:bg-accent" data-test="calendar-export-year">{t('calendar.export.year')}</a>
                    </li>
                {/if}
            </ul>
        </CalendarMenu>
        <button type="button" class="inline-flex h-8 items-center rounded-md border border-input bg-background px-3 text-sm hover:bg-accent" onclick={() => window.print()} data-test="calendar-print">
            {t('calendar.print')}
        </button>
    </div>
</div>
