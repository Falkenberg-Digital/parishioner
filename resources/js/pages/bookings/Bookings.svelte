<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import BookingFilter from '@/components/bookings/BookingFilter.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { approvalState, bookingState } from '@/lib/bookings';
    import type { RentalStatus } from '@/lib/bookings';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { create, duplicate, index as list, show } from '@/routes/bookings';

    type Row = {
        id: number;
        kind: string;
        title: string;
        start: number;
        end: number;
        status: string | null;
        rentalStatus: RentalStatus | null;
        parishes: string[];
        rooms: string[];
        roomApproval: string;
        equipmentApproval: string;
        series: string;
        mark: { colour: number; stands: 'single' | 'first' | 'series'; number: number | null } | null;
    };

    let {
        bookings,
        total,
        criteria,
        filter,
        refusal,
        colour,
        colourRules,
        mayCreate,
        creatable,
    }: {
        bookings: Row[];
        total: number;
        criteria: { name: string; kinds: string[]; options: { value: string; label: string }[] }[];
        filter: Record<string, string[]>;
        refusal: { criterion: string; kinds: string[] } | null;
        colour: string | null;
        colourRules: string[];
        mayCreate: boolean;
        creatable: string[];
    } = $props();

    const filtered = $derived(Object.keys(filter).length > 0);

    // The chart colours of the design tokens a colour rule marks rows with (ADR-0070 item 3).
    const swatches: Record<number, string> = {
        1: 'bg-chart-1',
        2: 'bg-chart-2',
        3: 'bg-chart-3',
        4: 'bg-chart-4',
        5: 'bg-chart-5',
    };

    // The colour rule is part of the list's address, beside the filter (FR-SER-016 criterion 4).
    function address(chosen: Record<string, string[]>, rule: string | null) {
        return rule === null ? chosen : { ...chosen, colour: rule };
    }

    function recolour(event: Event) {
        const rule = (event.currentTarget as HTMLSelectElement).value;

        router.get(list().url, address(filter, rule === '' ? null : rule), { preserveScroll: true });
    }

    // The filter is the query of the list's address, so a filtered list can be shared (ADR-0064 item 5).
    function apply(chosen: Record<string, string[]>) {
        router.get(list().url, address(chosen, colour), { preserveScroll: true });
    }
</script>

<AppHead title={t('bookings.title')} />

<div class="max-w-5xl space-y-6 p-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <Heading level={1} title={t('bookings.title')} description={t('bookings.description')} />
        {#if mayCreate}
            <Button onclick={() => router.visit(create())} data-test="create-booking">
                {t('bookings.create')}
            </Button>
        {/if}
    </div>

    {#if total > 0}
        <BookingFilter {criteria} {filter} {refusal} onapply={apply} />
    {/if}
    {#if filtered}
        <p class="text-sm text-muted-foreground" aria-live="polite" data-test="filter-count">
            {t('bookings.filter.count', { shown: bookings.length, total })}
        </p>
    {/if}

    {#if total > 0}
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <label for="colour-rule" class="font-medium">{t('bookings.colour.label')}</label>
            <select
                id="colour-rule"
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                value={colour ?? ''}
                onchange={recolour}
                data-test="colour-rule"
            >
                <option value="">{t('bookings.colour.none')}</option>
                {#each colourRules as rule (rule)}
                    <option value={rule}>{t(`bookings.colour.rule.${rule}`)}</option>
                {/each}
            </select>
            {#if colour !== null}
                <span class="text-muted-foreground" data-test="colour-in-use">
                    {t('bookings.colour.in_use', { rule: t(`bookings.colour.rule.${colour}`) })}
                </span>
            {/if}
        </div>
    {/if}

    {#if bookings.length === 0}
        <p class="text-sm text-muted-foreground">
            {t(filtered ? 'bookings.filter.none_match' : 'bookings.none')}
        </p>
    {:else}
        <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <caption class="sr-only">{t('bookings.title')}</caption>
            <thead class="border-b border-border">
                <tr>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.start')}</th>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.title')}</th>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.kind')}</th>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.state')}</th>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.parishes')}</th>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.rooms')}</th>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.approval.group.rooms')}</th>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.approval.group.equipment')}</th>
                    <th scope="col" class="py-2 pr-4 font-medium">{t('series.column')}</th>
                    <th scope="col" class="py-2 font-medium"><span class="sr-only">{t('bookings.actions')}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                {#each bookings as booking (booking.id)}
                    {@const state = bookingState(booking, t)}
                    <tr data-test="booking">
                        <td class="py-2 pr-4 whitespace-nowrap">
                            {formatDateTime(booking.start, formatting())}
                        </td>
                        <td class="py-2 pr-4">
                            <Link
                                href={show(booking.id)}
                                class="inline-flex min-h-6 items-center font-medium underline underline-offset-4"
                            >
                                {booking.title}
                            </Link>
                        </td>
                        <td class="py-2 pr-4">{t(`bookings.kind.${booking.kind}`)}</td>
                        <td class="py-2 pr-4">
                            {#if state !== null}
                                <StatusBadge label={state.text} tone={state.tone} />
                            {/if}
                        </td>
                        <td class="py-2 pr-4">{booking.parishes.join(', ')}</td>
                        <td class="py-2 pr-4 font-mono">{booking.rooms.join(', ')}</td>
                        {#each [booking.roomApproval, booking.equipmentApproval] as approval, index (index)}
                            {@const shown = approvalState(approval)}
                            <td class="py-2 pr-4">
                                <StatusBadge label={t(shown.label)} tone={shown.tone} />
                            </td>
                        {/each}
                        <td class="py-2 pr-4">
                            {booking.series === 'none' ? '' : t(`series.position.${booking.series}`)}
                            {#if booking.mark !== null}
                                <span class="flex items-center gap-2" data-test="colour-mark">
                                    <span class={`inline-block size-3 shrink-0 rounded-full ${swatches[booking.mark.colour] ?? ''}`} aria-hidden="true"></span>
                                    {booking.mark.stands === 'series'
                                        ? t('bookings.colour.mark.series', { number: String(booking.mark.number ?? '') })
                                        : t(`bookings.colour.mark.${booking.mark.stands}`)}
                                </span>
                            {/if}
                        </td>
                        <td class="py-2">
                            {#if creatable.includes(booking.kind)}
                                <Link href={duplicate(booking.id)} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="duplicate-row">
                                    {t('bookings.duplicate.action')}
                                    <span class="sr-only">: {booking.title}</span>
                                </Link>
                            {/if}
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
        </div>
    {/if}
</div>
