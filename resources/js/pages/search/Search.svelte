<script module lang="ts">
    import { index } from '@/routes/search';

    export const layout = {
        breadcrumbs: [{ title: 'search.title', href: index() }],
    };
</script>

<script lang="ts">
    // The ad-hoc search (ADR-0078): the form edits a search, running it is a visit to the address
    // that names it, and the result below belongs to the search of the address.
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { bookingState } from '@/lib/bookings';
    import type { RentalStatus } from '@/lib/bookings';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import {
        ALL_KINDS,
        inserted,
        offeredFor,
        relativeDate,
        relativeDays,
        rowFor,
        rowSummary,
        searchQuery,
        valueCount,
        withOperator,
        without,
    } from '@/lib/search';
    import type { Choice, SearchCriterion, SearchRow, SearchState } from '@/lib/search';
    import { show } from '@/routes/bookings';

    type Found = {
        id: number;
        kind: string;
        title: string;
        start: number;
        end: number;
        status: string | null;
        rentalStatus: RentalStatus | null;
        rooms: string[];
    };

    let {
        criteria,
        sections,
        common,
        choices,
        search,
        sizes,
        problems,
        result,
    }: {
        criteria: SearchCriterion[];
        sections: string[];
        common: string[];
        choices: Record<string, Choice[]>;
        search: SearchState;
        sizes: number[];
        problems: { row: number | null; fault: string }[];
        result: { total: number; pages: number; bookings: Found[] } | null;
    } = $props();

    let kinds = $state<string[]>([]);
    let rows = $state<SearchRow[]>([]);
    // The form shows the search of the address, again after every visit.
    $effect.pre(() => {
        kinds = [...search.kinds];
        rows = search.rows.map((row) => ({ ...row, v: [...row.v] }));
    });

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const byName = $derived(new Map(criteria.map((entry) => [entry.name, entry])));
    const offered = $derived(offeredFor(criteria, kinds));
    const shownSections = $derived(
        sections.filter((section) => offered.some((entry) => entry.section === section)),
    );
    const promoted = $derived(offered.filter((entry) => common.includes(entry.name)));

    function visit(state: SearchState) {
        const query = searchQuery(state);

        router.visit(query === '' ? index().url : `${index().url}?${query}`);
    }

    function address(page: number): string {
        const query = searchQuery({ ...search, page });

        return query === '' ? index().url : `${index().url}?${query}`;
    }

    function run(event: SubmitEvent) {
        event.preventDefault();
        visit({ kinds, rows, page: 1, size: search.size });
    }

    function toggleKind(kind: string, chosen: boolean) {
        kinds = ALL_KINDS.filter((name) => (name === kind ? chosen : kinds.includes(name)));
    }

    function add(entry: SearchCriterion, position: number = rows.length) {
        rows = inserted(rows, position, rowFor(entry));
    }

    // Another attribute resets the operator and the values of its row (FR-SRC-006 criterion 6).
    function changeAttribute(position: number, name: string) {
        const entry = byName.get(name);

        if (entry !== undefined) {
            rows[position] = { ...rowFor(entry), l: rows[position].l };
        }
    }

    function toggleValue(position: number, value: string, chosen: boolean) {
        const others = rows[position].v.filter((held) => held !== value);

        rows[position].v = chosen ? [...others, value] : others;
    }

    function dateInput(entry: SearchCriterion, row: SearchRow, value: string): string {
        const timed = entry.type === 'datetime' && (row.o === 'before' || row.o === 'after');

        return timed || value.includes('T') ? 'datetime-local' : 'date';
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

<div class="max-w-5xl space-y-6 p-4">
    <Heading level={1} title={t('search.title')} description={t('search.description')} />

    <form class="space-y-6" onsubmit={run} data-test="search-form">
        <fieldset class="space-y-2">
            <legend class="text-sm font-medium">{t('search.kinds')}</legend>
            <div class="flex flex-wrap gap-4">
                {#each ALL_KINDS as kind (kind)}
                    <label class="flex min-h-6 items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={kinds.includes(kind)}
                            onchange={(event) => toggleKind(kind, event.currentTarget.checked)}
                            data-test={`kind-${kind}`}
                        />
                        {t(`bookings.kind.${kind}`)}
                    </label>
                {/each}
            </div>
        </fieldset>

        <section class="space-y-3" aria-labelledby="search-rows">
            <h2 id="search-rows" class="text-base font-medium">{t('search.rows.title')}</h2>
            {#if rows.length === 0}
                <p class="text-sm text-muted-foreground" data-test="no-rows">{t('search.rows.none')}</p>
            {/if}
            {#each rows as row, position (position)}
                {@const entry = byName.get(row.a)}
                {@const count = valueCount(row.o)}
                <fieldset class="space-y-3 rounded-lg border border-border p-4" data-test="search-row">
                    <legend class="px-1 text-sm font-medium">
                        {t('search.row.label', { number: position + 1 })}
                    </legend>
                    <div class="flex flex-wrap items-end gap-3">
                        {#if position > 0}
                            <div class="space-y-1">
                                <label class="block text-sm" for={`row-${position}-linkage`}>{t('search.row.linkage')}</label>
                                <select
                                    id={`row-${position}-linkage`}
                                    class={field}
                                    bind:value={rows[position].l}
                                    data-test="row-linkage"
                                >
                                    <option value="and">{t('search.linkage.and')}</option>
                                    <option value="or">{t('search.linkage.or')}</option>
                                </select>
                            </div>
                        {/if}
                        <div class="space-y-1">
                            <label class="block text-sm" for={`row-${position}-attribute`}>{t('search.row.attribute')}</label>
                            <select
                                id={`row-${position}-attribute`}
                                class={field}
                                value={row.a}
                                onchange={(event) => changeAttribute(position, event.currentTarget.value)}
                                data-test="row-attribute"
                            >
                                {#if !offered.some((candidate) => candidate.name === row.a)}
                                    <option value={row.a} disabled>{entry?.label ?? row.a}</option>
                                {/if}
                                {#each shownSections as section (section)}
                                    <optgroup label={t(`criteria.section.${section}`)}>
                                        {#each offered.filter((candidate) => candidate.section === section) as candidate (candidate.name)}
                                            <option value={candidate.name}>{candidate.label}</option>
                                        {/each}
                                    </optgroup>
                                {/each}
                            </select>
                        </div>
                        {#if entry !== undefined}
                            <div class="space-y-1">
                                <label class="block text-sm" for={`row-${position}-operator`}>{t('search.row.operator')}</label>
                                <select
                                    id={`row-${position}-operator`}
                                    class={field}
                                    value={row.o}
                                    onchange={(event) => (rows[position] = withOperator(rows[position], event.currentTarget.value))}
                                    data-test="row-operator"
                                >
                                    {#each entry.operators as operator (operator)}
                                        <option value={operator}>{t(`criteria.operator.${operator}`)}</option>
                                    {/each}
                                </select>
                            </div>
                            {#if count === 'one' || count === 'two'}
                                {#each row.v as value, place (place)}
                                    {@const label = count === 'two' ? t(place === 0 ? 'search.row.from' : 'search.row.until') : t('search.row.value')}
                                    <div class="space-y-1">
                                        <label class="block text-sm" for={`row-${position}-value-${place}`}>
                                            {label}
                                            {#if entry.type === 'duration'}
                                                <span class="text-muted-foreground">{t('search.row.minutes')}</span>
                                            {/if}
                                        </label>
                                        {#if entry.type === 'date' || entry.type === 'datetime'}
                                            {@const days = relativeDays(value)}
                                            <div class="flex flex-wrap gap-2">
                                                <select
                                                    class={field}
                                                    aria-label={t('search.date.mode')}
                                                    value={days === null ? 'fixed' : 'relative'}
                                                    onchange={(event) => (rows[position].v[place] = event.currentTarget.value === 'relative' ? 'today' : '')}
                                                    data-test="date-mode"
                                                >
                                                    <option value="fixed">{t('search.date.fixed')}</option>
                                                    <option value="relative">{t('search.date.relative')}</option>
                                                </select>
                                                {#if days === null}
                                                    <Input
                                                        id={`row-${position}-value-${place}`}
                                                        type={dateInput(entry, row, value)}
                                                        class="w-auto"
                                                        bind:value={rows[position].v[place]}
                                                        data-test="row-value"
                                                    />
                                                {:else}
                                                    <Input
                                                        id={`row-${position}-value-${place}`}
                                                        type="number"
                                                        class="w-24"
                                                        step="1"
                                                        value={days}
                                                        aria-describedby={`row-${position}-offset-${place}`}
                                                        onchange={(event) => (rows[position].v[place] = relativeDate(Number(event.currentTarget.value)))}
                                                        data-test="row-value"
                                                    />
                                                    <span id={`row-${position}-offset-${place}`} class="self-center text-xs text-muted-foreground">
                                                        {t('search.date.offset')}
                                                    </span>
                                                {/if}
                                            </div>
                                        {:else if entry.type === 'duration' || entry.type === 'number'}
                                            <Input
                                                id={`row-${position}-value-${place}`}
                                                type="number"
                                                class="w-28"
                                                min="0"
                                                step="1"
                                                bind:value={rows[position].v[place]}
                                                data-test="row-value"
                                            />
                                        {:else}
                                            <Input
                                                id={`row-${position}-value-${place}`}
                                                type="text"
                                                class="w-64"
                                                maxlength={200}
                                                bind:value={rows[position].v[place]}
                                                data-test="row-value"
                                            />
                                        {/if}
                                    </div>
                                {/each}
                            {/if}
                            {#if entry.name === 'role_assignment'}
                                <div class="space-y-1">
                                    <label class="block text-sm" for={`row-${position}-role`}>{t('search.row.role')}</label>
                                    <select
                                        id={`row-${position}-role`}
                                        class={field}
                                        value={row.r ?? ''}
                                        onchange={(event) => (rows[position].r = event.currentTarget.value === '' ? null : event.currentTarget.value)}
                                        data-test="row-role"
                                    >
                                        <option value="">{t('search.row.any_role')}</option>
                                        {#each choices.role ?? [] as role (role.value)}
                                            <option value={String(role.value)}>{role.label}</option>
                                        {/each}
                                    </select>
                                </div>
                            {/if}
                        {/if}
                    </div>
                    {#if entry !== undefined && count === 'many'}
                        {@const options = entry.choices === null ? [] : (choices[entry.choices] ?? [])}
                        <fieldset class="space-y-1">
                            <legend class="text-sm">{t('search.row.value')}</legend>
                            {#if options.length === 0}
                                <p class="text-sm text-muted-foreground">{t('search.choices.none')}</p>
                            {/if}
                            <div class="grid max-h-40 gap-x-4 gap-y-1 overflow-y-auto sm:grid-cols-2 lg:grid-cols-3">
                                {#each options as option (option.value)}
                                    <label class="flex min-h-6 items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={row.v.includes(String(option.value))}
                                            onchange={(event) => toggleValue(position, String(option.value), event.currentTarget.checked)}
                                            data-test="row-choice"
                                        />
                                        {option.label}
                                    </label>
                                {/each}
                            </div>
                        </fieldset>
                    {/if}
                    {#if row.a === 'full_text'}
                        <p class="text-xs text-muted-foreground" data-test="full-text-covers">{t('search.full_text.covers')}</p>
                    {/if}
                    <div class="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" size="sm" onclick={() => (rows = without(rows, position))} data-test="remove-row">
                            {t('search.row.remove')}
                            <span class="sr-only">: {t('search.row.label', { number: position + 1 })}</span>
                        </Button>
                        {#if offered.length > 0}
                            <Button type="button" variant="outline" size="sm" onclick={() => add(promoted[0] ?? offered[0], position)} data-test="insert-row">
                                {t('search.row.insert')}
                                <span class="sr-only">: {t('search.row.label', { number: position + 1 })}</span>
                            </Button>
                        {/if}
                    </div>
                </fieldset>
            {/each}
        </section>

        <section class="space-y-3" aria-labelledby="search-add">
            <h2 id="search-add" class="text-base font-medium">{t('search.add.title')}</h2>
            {#if promoted.length > 0}
                <div class="space-y-2" data-test="common-criteria">
                    <h3 class="text-sm font-medium">{t('search.add.common')}</h3>
                    <div class="flex flex-wrap gap-2">
                        {#each promoted as entry (entry.name)}
                            <Button type="button" variant="outline" size="sm" onclick={() => add(entry)} data-test={`common-${entry.name}`}>
                                {entry.label}
                            </Button>
                        {/each}
                    </div>
                </div>
            {/if}
            {#each shownSections as section (section)}
                <details class="rounded-lg border border-border" data-test={`section-${section}`}>
                    <summary class="min-h-6 cursor-pointer p-3 text-sm font-medium">
                        {t(`criteria.section.${section}`)}
                    </summary>
                    <div class="flex flex-wrap gap-2 border-t border-border p-3">
                        {#each offered.filter((entry) => entry.section === section) as entry (entry.name)}
                            <Button type="button" variant="outline" size="sm" onclick={() => add(entry)} data-test={`add-${entry.name}`}>
                                {entry.label}
                            </Button>
                        {/each}
                    </div>
                </details>
            {/each}
        </section>

        <div class="flex flex-wrap gap-2">
            <Button type="submit" data-test="run-search">{t('search.run')}</Button>
            {#if search.rows.length > 0 || rows.length > 0}
                <Button type="button" variant="outline" onclick={() => router.visit(index().url)} data-test="clear-search">
                    {t('search.reset')}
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
                            onclick={() => visit({ ...search, rows: without(search.rows, position), page: 1 })}
                            data-test="remove-chip"
                        >
                            {t('search.row.remove')}
                        </Button>
                    </li>
                {/each}
            </ul>
        {/if}

        {#if result !== null}
            <p class="text-sm" aria-live="polite" data-test="search-count">
                {t('search.count', { count: result.total })}
            </p>
            {#if result.total === 0}
                <p class="text-sm text-muted-foreground" data-test="nothing-found">{t('search.nothing')}</p>
            {:else}
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">{t('search.result.title')}</caption>
                        <thead class="border-b border-border">
                            <tr>
                                <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.start')}</th>
                                <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.title')}</th>
                                <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.kind')}</th>
                                <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.state')}</th>
                                <th scope="col" class="py-2 font-medium">{t('bookings.field.rooms')}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            {#each result.bookings as booking (booking.id)}
                                {@const state = bookingState(booking, t)}
                                <tr data-test="found-booking">
                                    <td class="py-2 pr-4 whitespace-nowrap">{formatDateTime(booking.start, formatting())}</td>
                                    <td class="py-2 pr-4">
                                        <Link href={show(booking.id)} class="inline-flex min-h-6 items-center font-medium underline underline-offset-4">
                                            {booking.title}
                                        </Link>
                                    </td>
                                    <td class="py-2 pr-4">{t(`bookings.kind.${booking.kind}`)}</td>
                                    <td class="py-2 pr-4">
                                        {#if state !== null}
                                            <StatusBadge label={state.text} tone={state.tone} />
                                        {/if}
                                    </td>
                                    <td class="py-2 font-mono">{booking.rooms.join(', ')}</td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>
            {/if}
            <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
                <div class="flex items-center gap-2">
                    <label for="page-size">{t('search.page_size')}</label>
                    <select
                        id="page-size"
                        class={field}
                        value={String(search.size)}
                        onchange={(event) => visit({ ...search, size: Number(event.currentTarget.value), page: 1 })}
                        data-test="page-size"
                    >
                        {#each sizes as size (size)}
                            <option value={String(size)}>{size}</option>
                        {/each}
                    </select>
                </div>
                <nav class="flex items-center gap-4" aria-label={t('search.pagination')}>
                    {#if search.page > 1}
                        <Link href={address(search.page - 1)} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="previous-page">
                            {t('search.page.previous')}
                        </Link>
                    {/if}
                    <span data-test="page-of">{t('search.page.of', { page: search.page, pages: result.pages })}</span>
                    {#if search.page < result.pages}
                        <Link href={address(search.page + 1)} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="next-page">
                            {t('search.page.next')}
                        </Link>
                    {/if}
                </nav>
            </div>
        {/if}
    </section>
</div>
