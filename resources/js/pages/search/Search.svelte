<script module lang="ts">
    import { advanced as index, index as quick } from '@/routes/search';

    export const layout = {
        breadcrumbs: [
            { title: 'quick.title', href: quick() },
            { title: 'search.title', href: index() },
        ],
    };
</script>

<script lang="ts">
    // The criteria search, the advanced search behind the quick one (ADR-0078, ADR-0082 item 2): the form edits a search, running it is a visit to the address
    // that names it, and the result below belongs to the search of the address.
    import { router } from '@inertiajs/svelte';
    import type { ComponentProps } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import CriteriaEditor from '@/components/lists/CriteriaEditor.svelte';
    import ResultTable from '@/components/lists/ResultTable.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';
    import { DEFAULT_SIZE, joined, viewQuery } from '@/lib/results';
    import type { ViewState } from '@/lib/results';
    import { rowSummary, searchQuery, without } from '@/lib/search';
    import type { Choice, SearchCriterion, SearchRow, SearchState } from '@/lib/search';
    import { create } from '@/routes/lists';

    let {
        criteria,
        sections,
        common,
        choices,
        search,
        view,
        problems,
        result,
    }: {
        criteria: SearchCriterion[];
        sections: string[];
        common: string[];
        choices: Record<string, Choice[]>;
        search: SearchState;
        view: ViewState;
        problems: { row: number | null; fault: string }[];
        result: ComponentProps<typeof ResultTable>['result'];
    } = $props();

    let kinds = $state<string[]>([]);
    let rows = $state<SearchRow[]>([]);
    // The form shows the search of the address, again after every visit.
    $effect.pre(() => {
        kinds = [...search.kinds];
        rows = search.rows.map((row) => ({ ...row, v: [...row.v] }));
    });

    const byName = $derived(new Map(criteria.map((entry) => [entry.name, entry])));

    // Another search starts on its first page and keeps how its result is looked at.
    function visit(state: SearchState) {
        router.visit(address(state, { ...view, page: 1 }));
    }

    function address(state: SearchState, looked: ViewState): string {
        return joined(index().url, searchQuery(state), viewQuery(looked));
    }

    function run(event: SubmitEvent) {
        event.preventDefault();
        visit({ kinds, rows });
    }

    // What a new list takes over from the search: its rows, its columns and its order.
    function handedOver(): string {
        const kept: ViewState = { ...view, page: 1, size: DEFAULT_SIZE, q: '', parish: null, from: null, until: null, past: view.pastDefault, sep: '', stat: '', colour: '' };

        return joined(create().url, searchQuery(search), viewQuery(kept));
    }

    function problemText(problem: { row: number | null; fault: string }): string {
        const message = t(`search.fault.${problem.fault}`);
        const row = problem.row === null ? undefined : search.rows[problem.row];

        return row === undefined || problem.row === null
            ? message
            : t('search.problem.row', {
                  number: problem.row + 1,
                  attribute: byName.get(row.a)?.label ?? row.a,
                  message,
              });
    }
</script>

<AppHead title={t('search.title')} />

<div class="max-w-7xl space-y-6 p-4">
    <Heading level={1} title={t('search.title')} description={t('search.description')} />

    <form class="space-y-6" onsubmit={run} data-test="search-form">
        <CriteriaEditor {criteria} {sections} {common} {choices} bind:kinds bind:rows />

        <div class="flex flex-wrap gap-2">
            <Button type="submit" data-test="run-search">{t('search.run')}</Button>
            {#if search.rows.length > 0 || rows.length > 0}
                <Button type="button" variant="outline" onclick={() => router.visit(index().url)} data-test="clear-search">
                    {t('search.reset')}
                </Button>
            {/if}
            {#if search.rows.length > 0 && problems.length === 0}
                <!-- The search of the address becomes the definition of a new list (FR-SRC-009). -->
                <Button
                    type="button"
                    variant="outline"
                    onclick={() => router.visit(handedOver())}
                    data-test="save-as-list"
                >
                    {t('search.save_as_list')}
                </Button>
            {/if}
        </div>
    </form>

    <section class="space-y-4" aria-labelledby="search-result">
        <h2 id="search-result" class="text-base font-medium">{t('search.result.title')}</h2>

        {#if problems.length > 0}
            <div role="alert" class="space-y-1 text-sm text-destructive" data-test="search-problems">
                <p>{t('search.refused')}</p>
                <ul class="list-disc pl-5">
                    {#each problems as problem, position (position)}
                        <li>{problemText(problem)}</li>
                    {/each}
                </ul>
            </div>
        {/if}

        {#if search.rows.length === 0}
            <p class="text-sm text-muted-foreground" data-test="no-criterion">{t('search.no_criterion')}</p>
        {:else}
            <ul class="flex flex-wrap gap-2" aria-label={t('search.summary.title')} data-test="search-summary">
                {#each search.rows as row, position (position)}
                    {@const text = rowSummary(row, criteria, choices, t)}
                    <li class="flex items-center gap-2 rounded-md border border-border px-2 py-1 text-sm" data-test="summary-chip">
                        <span>
                            {#if position > 0}
                                <span class="text-muted-foreground">{t(`search.linkage.${row.l === 'or' ? 'or' : 'and'}`)}</span>
                            {/if}
                            {text}
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            aria-label={t('search.summary.remove', { criterion: text })}
                            onclick={() => visit({ ...search, rows: without(search.rows, position) })}
                            data-test="remove-chip"
                        >
                            {t('search.row.remove')}
                        </Button>
                    </li>
                {/each}
            </ul>
        {/if}

        <ResultTable
            {result}
            {view}
            address={(next) => address(search, next)}
            columns={(names) => router.visit(address(search, { ...view, cols: names === null ? '' : names.join(','), stat: '' }))}
        />
    </section>
</div>
