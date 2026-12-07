<script module lang="ts">
    import { index } from '@/routes/search';

    export const layout = {
        breadcrumbs: [{ title: 'quick.title', href: index() }],
    };
</script>

<script lang="ts">
    // The quick search (ADR-0082): the text comes from the field of every page, the address names
    // the kind shown, the filters and the page, and every change is a visit to another address.
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { formatDate, formatTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { EXACT, endedBegin, filtered, hitAddress, ofKind, pagerPages, quickQuery } from '@/lib/quick';
    import type { QuickHit, QuickState } from '@/lib/quick';
    import { joined } from '@/lib/results';
    import { show as showBooking } from '@/routes/bookings';
    import { show as showList } from '@/routes/lists';
    import { advanced } from '@/routes/search';

    type Facet = { name: string; values: { value: string; label: string | null; count: number }[] };

    let {
        search,
        searched,
        kinds,
        groups,
        result,
    }: {
        search: QuickState;
        searched: boolean;
        kinds: { kind: string; total: number }[];
        groups: { kind: string; total: number; hits: QuickHit[] }[];
        result: {
            kind: string;
            total: number;
            page: number;
            pages: number;
            size: number;
            hits: QuickHit[];
            facets: Facet[];
            criteria: string | null;
        } | null;
    } = $props();

    const format = $derived(formatting());
    const here = $derived(address(search));
    const total = $derived(kinds.reduce((sum, entry) => sum + entry.total, 0));
    const chosen = $derived(Object.entries(search.filters).filter(([, value]) => value !== ''));
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const link = 'inline-flex min-h-6 items-center underline underline-offset-4';

    function address(state: QuickState): string {
        return joined(index().url, quickQuery(state));
    }

    function count(number: number): string {
        return number > EXACT ? t('quick.more_than', { count: EXACT }) : String(number);
    }

    function leadsTo(hit: QuickHit): string {
        return hitAddress(
            hit,
            { booking: (id) => showBooking(id).url, list: (id) => showList(id).url, criteria: advanced().url },
            here,
        );
    }

    // The name of a value of a filter: a record by its name, a kind and a period in the reader's language.
    function valueLabel(filter: string, value: string, label: string | null): string {
        if (label !== null) {
            return label;
        }

        return filter === 'fk' ? t(`bookings.kind.${value}`) : filter === 'fw' ? t(`quick.period.${value}`) : value;
    }

    function chosenLabel(filter: string, value: string): string {
        const offered = result?.facets.find((facet) => facet.name === filter)?.values.find((entry) => entry.value === value);

        return valueLabel(filter, value, offered?.label ?? null);
    }
</script>

{#snippet row(hit: QuickHit)}
    <li class="border-b border-border last:border-b-0" data-test="quick-hit" data-type={hit.type}>
        <Link href={leadsTo(hit)} class="grid gap-x-4 gap-y-0.5 px-4 py-2.5 hover:bg-muted/50 sm:grid-cols-[9rem_1fr_auto]">
            <span class="text-sm text-muted-foreground tabular-nums">
                {#if hit.start !== null}
                    {formatDate(hit.start, format)}, {formatTime(hit.start, format)}
                {:else}
                    {t(`quick.type.${hit.type}`)}
                {/if}
            </span>
            <span class="min-w-0">
                <span class="block font-medium break-words">{hit.name}</span>
                {#if hit.details.length > 0}
                    <span class="block text-sm break-words text-muted-foreground">{hit.details.join(' · ')}</span>
                {/if}
            </span>
            {#if hit.type === 'booking' && hit.tag !== null}
                <span class="text-sm text-muted-foreground">{t(`bookings.kind.${hit.tag}`)}</span>
            {/if}
        </Link>
    </li>
{/snippet}

<AppHead title={t('quick.title')} />

<div class="max-w-5xl space-y-6 p-4">
    <Heading
        level={1}
        title={search.q.trim() === '' ? t('quick.title') : t('quick.title_for', { text: search.q.trim() })}
        description={t('quick.description')}
    />

    <p class="text-sm">
        <Link href={advanced().url} class={link} data-test="advanced-search">{t('quick.advanced')}</Link>
    </p>

    {#if !searched}
        <p class="text-sm text-muted-foreground" data-test="quick-no-text">{t('quick.no_text')}</p>
    {:else if kinds.length === 0}
        <p class="text-sm text-muted-foreground" data-test="quick-nothing">{t('quick.nothing', { text: search.q.trim() })}</p>
    {:else}
        <nav aria-label={t('quick.kinds')} data-test="quick-kinds">
            <ul class="flex flex-wrap gap-x-1 border-b border-border text-sm">
                <li>
                    <Link
                        href={address(ofKind(search, ''))}
                        aria-current={search.kind === '' ? 'page' : undefined}
                        class="inline-flex min-h-9 items-center border-b-2 px-3 {search.kind === '' ? 'border-foreground font-medium' : 'border-transparent text-muted-foreground hover:text-foreground'}"
                        data-test="quick-kind-all"
                    >
                        {t('quick.kind.all')}
                        <span class="ml-1.5 text-muted-foreground">{count(total)}</span>
                    </Link>
                </li>
                {#each kinds as entry (entry.kind)}
                    <li>
                        <Link
                            href={address(ofKind(search, entry.kind))}
                            aria-current={search.kind === entry.kind ? 'page' : undefined}
                            class="inline-flex min-h-9 items-center border-b-2 px-3 {search.kind === entry.kind ? 'border-foreground font-medium' : 'border-transparent text-muted-foreground hover:text-foreground'}"
                            data-test="quick-kind"
                            data-kind={entry.kind}
                        >
                            {t(`quick.kind.${entry.kind}`)}
                            <span class="ml-1.5 text-muted-foreground">{count(entry.total)}</span>
                        </Link>
                    </li>
                {/each}
            </ul>
        </nav>

        {#if search.kind === ''}
            {#each groups as group (group.kind)}
                <section class="rounded-lg border border-border" aria-labelledby="quick-group-{group.kind}" data-test="quick-group" data-kind={group.kind}>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-2.5">
                        <h2 id="quick-group-{group.kind}" class="text-sm font-medium">{t(`quick.kind.${group.kind}`)}</h2>
                        {#if group.total > group.hits.length}
                            <Link href={address(ofKind(search, group.kind))} class="{link} text-sm" data-test="quick-show-all">
                                {t('quick.show_all', { kind: t(`quick.kind.${group.kind}`), count: count(group.total) })}
                            </Link>
                        {/if}
                    </div>
                    <ul>
                        {#each group.hits as hit, position (`${hit.type}-${hit.id}`)}
                            {#if endedBegin(group.hits, position)}
                                <li class="border-b border-border bg-muted/50 px-4 py-1 text-xs font-medium text-muted-foreground" data-test="quick-ended">
                                    {t('quick.ended')}
                                </li>
                            {/if}
                            {@render row(hit)}
                        {/each}
                    </ul>
                </section>
            {/each}
        {:else if result !== null}
            {#if result.facets.length > 0 || chosen.length > 0}
                <section class="space-y-3" aria-label={t('quick.filters')} data-test="quick-filters">
                    <div class="flex flex-wrap items-end gap-3">
                        {#each result.facets as facet (facet.name)}
                            {#if (search.filters[facet.name] ?? '') === '' && facet.values.length > 1}
                                <div class="flex flex-col gap-1 text-sm">
                                    <label for="quick-filter-{facet.name}">{t(`quick.filter.${facet.name}`)}</label>
                                    <select
                                        id="quick-filter-{facet.name}"
                                        class={field}
                                        value=""
                                        onchange={(event) => router.visit(address(filtered(search, facet.name, event.currentTarget.value)))}
                                        data-test="quick-filter"
                                        data-filter={facet.name}
                                    >
                                        <option value="">{t('quick.filter.any')}</option>
                                        {#each facet.values as entry (entry.value)}
                                            <option value={entry.value}>{valueLabel(facet.name, entry.value, entry.label)} ({entry.count})</option>
                                        {/each}
                                    </select>
                                </div>
                            {/if}
                        {/each}
                        {#if result.criteria !== null}
                            <Link href={result.criteria} class="{link} ml-auto text-sm" data-test="quick-to-criteria">{t('quick.to_criteria')}</Link>
                        {/if}
                    </div>
                    {#if chosen.length > 0}
                        <ul class="flex flex-wrap gap-2" aria-label={t('quick.chosen')} data-test="quick-chosen">
                            {#each chosen as [filter, value] (filter)}
                                {@const text = `${t(`quick.filter.${filter}`)}: ${chosenLabel(filter, value)}`}
                                <li class="flex items-center gap-2 rounded-md border border-border px-2 py-1 text-sm" data-test="quick-chip">
                                    <span>{text}</span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        aria-label={t('quick.filter.remove', { filter: text })}
                                        onclick={() => router.visit(address(filtered(search, filter, '')))}
                                        data-test="quick-remove-filter"
                                    >
                                        {t('search.row.remove')}
                                    </Button>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>
            {/if}

            <section class="rounded-lg border border-border" aria-labelledby="quick-result">
                <h2 id="quick-result" class="border-b border-border px-4 py-2.5 text-sm font-medium" data-test="quick-count">
                    {t('quick.count', { kind: t(`quick.kind.${result.kind}`), count: count(result.total) })}
                </h2>
                {#if result.hits.length === 0}
                    <p class="px-4 py-3 text-sm text-muted-foreground" data-test="quick-none-left">{t('quick.none_left')}</p>
                {:else}
                    <ul>
                        {#each result.hits as hit, position (`${hit.type}-${hit.id}`)}
                            {#if endedBegin(result.hits, position)}
                                <li class="border-b border-border bg-muted/50 px-4 py-1 text-xs font-medium text-muted-foreground" data-test="quick-ended">
                                    {t('quick.ended')}
                                </li>
                            {/if}
                            {@render row(hit)}
                        {/each}
                    </ul>
                {/if}
            </section>

            {#if result.pages > 1}
                <nav class="flex flex-wrap items-center justify-center gap-2 text-sm" aria-label={t('search.pagination')} data-test="quick-pager">
                    {#if result.page > 1}
                        <Link href={address({ ...search, page: result.page - 1 })} class={link} data-test="previous-page">{t('search.page.previous')}</Link>
                    {/if}
                    {#each pagerPages(result.page, result.pages) as number, position (position)}
                        {#if number === null}
                            <span aria-hidden="true">…</span>
                        {:else if number === result.page}
                            <span aria-current="page" class="inline-flex min-h-6 min-w-6 items-center justify-center rounded-md border border-foreground px-2 font-medium" data-test="current-page">
                                <span class="sr-only">{t('quick.page', { page: number })}</span>
                                <span aria-hidden="true">{number}</span>
                            </span>
                        {:else}
                            <Link href={address({ ...search, page: number })} class="inline-flex min-h-6 min-w-6 items-center justify-center px-2 underline underline-offset-4" data-test="page-link">
                                <span class="sr-only">{t('quick.page', { page: number })}</span>
                                <span aria-hidden="true">{number}</span>
                            </Link>
                        {/if}
                    {/each}
                    {#if result.page < result.pages}
                        <Link href={address({ ...search, page: result.page + 1 })} class={link} data-test="next-page">{t('search.page.next')}</Link>
                    {/if}
                </nav>
            {/if}
        {/if}
    {/if}
</div>
