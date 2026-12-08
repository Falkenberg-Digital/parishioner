<script lang="ts">
    // The rows of criteria as a form edits them (ADR-0078 items 6 and 8, ADR-0079 item 10): the
    // booking kinds, the rows with attribute, operator, values and linkage, and where a row is
    // added from. The ad-hoc search and the editor of a saved list share it.
    import { Button } from '@/components/ui/button';
    import { Plus, X } from '@/components/ui/icon';
    import { Input } from '@/components/ui/input';
    import { t } from '@/lib/i18n';
    import {
        ALL_KINDS,
        inserted,
        offeredFor,
        relativeDate,
        relativeDays,
        rowFor,
        segments,
        valueCount,
        withOperator,
        without,
    } from '@/lib/search';
    import type { Choice, SearchCriterion, SearchRow } from '@/lib/search';

    let {
        criteria,
        sections,
        common,
        choices,
        kinds = $bindable(),
        rows = $bindable(),
        linkages = ['and', 'or'],
        errors = {},
    }: {
        criteria: SearchCriterion[];
        sections: string[];
        common: string[];
        choices: Record<string, Choice[]>;
        kinds: string[];
        rows: SearchRow[];
        /** The linkages a row may have: two in a search, four in a list (FR-LST-005). */
        linkages?: string[];
        /** What the server refused, by `kinds` and `rows.N`. */
        errors?: Record<string, string | undefined>;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const byName = $derived(new Map(criteria.map((entry) => [entry.name, entry])));
    // A deactivated entry stays in a stored definition but is not offered for a new row.
    const offered = $derived(offeredFor(criteria, kinds).filter((entry) => entry.active !== false));
    const shownSections = $derived(
        sections.filter((section) => offered.some((entry) => entry.section === section)),
    );
    const promoted = $derived(offered.filter((entry) => common.includes(entry.name)));
    const blocks = $derived(segments(rows));
    let adding = $state(false);
    let query = $state('');
    // What the add panel lists: the frequent criteria and the sections, or what the search finds.
    const found = $derived(
        query.trim() === '' ? [] : offered.filter((entry) => entry.label.toLowerCase().includes(query.trim().toLowerCase())),
    );

    function toggleKind(kind: string, chosen: boolean) {
        kinds = ALL_KINDS.filter((name) => (name === kind ? chosen : kinds.includes(name)));
    }

    function add(entry: SearchCriterion, position: number = rows.length) {
        rows = inserted(rows, position, rowFor(entry));
    }

    function addFromPanel(entry: SearchCriterion) {
        add(entry);
        adding = false;
        query = '';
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
</script>

    <fieldset class="space-y-2">
        <legend class="sr-only">{t('search.kinds')}</legend>
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm text-muted-foreground" aria-hidden="true">{t('search.kinds')}</span>
            {#each ALL_KINDS as kind (kind)}
                <label class="flex min-h-7 items-center gap-1.5 rounded-full border border-border px-3 text-sm {kinds.includes(kind) ? 'bg-accent font-medium' : ''}">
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
        {#if errors.kinds}
            <p role="alert" class="text-sm text-destructive" data-test="kinds-error">{errors.kinds}</p>
        {/if}
    </fieldset>

    <section class="space-y-2" aria-labelledby="search-rows">
        <h2 id="search-rows" class="sr-only">{t('search.rows.title')}</h2>
        {#if rows.length === 0}
            <p class="text-sm text-muted-foreground" data-test="no-rows">{t('search.rows.none')}</p>
        {/if}
        {#snippet editor(position: number)}
            {@const row = rows[position]}
            {@const entry = byName.get(row.a)}
            {@const count = valueCount(row.o)}
            <div class="space-y-2 rounded-lg border border-border bg-background p-2" role="group" aria-label={t('search.row.label', { number: position + 1 })} data-test="search-row">
                {#if errors[`rows.${position}`]}
                    <p role="alert" class="text-sm text-destructive" data-test="row-error">{errors[`rows.${position}`]}</p>
                {/if}
                {#if position > 0}
                    <div class="flex items-center gap-2">
                        <label class="sr-only" for={`row-${position}-linkage`}>{t('search.row.linkage')}</label>
                        <select
                            id={`row-${position}-linkage`}
                            class="h-7 rounded-full border border-input bg-muted px-2 text-xs font-semibold"
                            bind:value={rows[position].l}
                            data-test="row-linkage"
                        >
                            {#each linkages as linkage (linkage)}
                                <option value={linkage}>{t(`search.linkage.${linkage}`)}</option>
                            {/each}
                        </select>
                    </div>
                {/if}
                <div class="flex flex-wrap items-center gap-2">
                    <label class="sr-only" for={`row-${position}-attribute`}>{t('search.row.attribute')}</label>
                    <select
                        id={`row-${position}-attribute`}
                        class="{field} w-44 max-w-full"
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
                    {#if entry !== undefined}
                        <label class="sr-only" for={`row-${position}-operator`}>{t('search.row.operator')}</label>
                        <select
                            id={`row-${position}-operator`}
                            class="{field} w-40 max-w-full"
                            value={row.o}
                            onchange={(event) => (rows[position] = withOperator(rows[position], event.currentTarget.value))}
                            data-test="row-operator"
                        >
                            {#each entry.operators as operator (operator)}
                                <option value={operator}>{t(`criteria.operator.${operator}`)}</option>
                            {/each}
                        </select>
                        {#if count === 'one' || count === 'two'}
                            {#each row.v as value, place (place)}
                                {@const label = count === 'two' ? t(place === 0 ? 'search.row.from' : 'search.row.until') : t('search.row.value')}
                                <div class="flex items-center gap-1.5">
                                    <label class={count === 'two' ? 'text-sm text-muted-foreground' : 'sr-only'} for={`row-${position}-value-${place}`}>
                                        {label}
                                        {#if entry.type === 'duration'}
                                            <span class="text-muted-foreground">{t('search.row.minutes')}</span>
                                        {/if}
                                    </label>
                                    {#if entry.type === 'date' || entry.type === 'datetime'}
                                        {@const days = relativeDays(value)}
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
                                            <span id={`row-${position}-offset-${place}`} class="text-xs text-muted-foreground">
                                                {t('search.date.offset')}
                                            </span>
                                        {/if}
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
                                            class="w-56 max-w-full"
                                            maxlength={200}
                                            bind:value={rows[position].v[place]}
                                            data-test="row-value"
                                        />
                                    {/if}
                                </div>
                            {/each}
                        {/if}
                        {#if entry.name === 'role_assignment'}
                            <label class="sr-only" for={`row-${position}-role`}>{t('search.row.role')}</label>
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
                        {/if}
                    {/if}
                    <span class="ml-auto flex items-center">
                        {#if offered.length > 0}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-8"
                                aria-label={`${t('search.row.insert')}: ${t('search.row.label', { number: position + 1 })}`}
                                onclick={() => add(promoted[0] ?? offered[0], position)}
                                data-test="insert-row"
                            >
                                <Plus class="size-4" aria-hidden="true" />
                            </Button>
                        {/if}
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            aria-label={`${t('search.row.remove')}: ${t('search.row.label', { number: position + 1 })}`}
                            onclick={() => (rows = without(rows, position))}
                            data-test="remove-row"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </Button>
                    </span>
                </div>
                {#if entry !== undefined && count === 'many'}
                    {@const options = entry.choices === null ? [] : (choices[entry.choices] ?? [])}
                    <fieldset class="space-y-1">
                        <legend class="sr-only">{t('search.row.value')}</legend>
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
            </div>
        {/snippet}
        {#each blocks as block (block.from)}
            {#if block.group === null}
                {@render editor(block.from)}
            {:else}
                <div class="space-y-2 rounded-lg border-l-4 border-foreground bg-muted/40 p-2" role="group" aria-label={t('lists.priority.label', { number: block.group })} data-test="priority-group">
                    <p class="text-xs font-semibold tracking-wider text-muted-foreground uppercase">{t('lists.priority.label', { number: block.group })}</p>
                    {#each { length: block.to - block.from } as _, offset (offset)}
                        {@render editor(block.from + offset)}
                    {/each}
                </div>
            {/if}
        {/each}
    </section>

    <section class="space-y-2" aria-labelledby="search-add">
        <h2 id="search-add" class="sr-only">{t('search.add.title')}</h2>
        <Button type="button" variant="outline" aria-expanded={adding} onclick={() => (adding = !adding)} data-test="add-criterion">
            <Plus class="size-4" aria-hidden="true" />
            {t('search.add.title')}
        </Button>
        {#if adding}
            <div class="space-y-2 rounded-lg border border-border bg-background p-2" data-test="add-panel">
                <Input
                    type="search"
                    bind:value={query}
                    placeholder={t('search.add.search')}
                    aria-label={t('search.add.search')}
                    autocomplete="off"
                    data-test="add-search"
                />
                <div class="max-h-72 space-y-2 overflow-y-auto">
                    {#if query.trim() !== ''}
                        {#if found.length === 0}
                            <p class="p-1 text-sm text-muted-foreground" data-test="add-none">{t('search.add.none')}</p>
                        {/if}
                        <div class="flex flex-wrap gap-2">
                            {#each found as entry (entry.name)}
                                <Button type="button" variant="outline" size="sm" onclick={() => addFromPanel(entry)} data-test={`add-${entry.name}`}>
                                    {entry.label}
                                    <span class="text-muted-foreground">· {t(`criteria.section.${entry.section}`)}</span>
                                </Button>
                            {/each}
                        </div>
                    {:else}
                        {#if promoted.length > 0}
                            <div class="space-y-1" data-test="common-criteria">
                                <h3 class="text-xs font-semibold tracking-wider text-muted-foreground uppercase">{t('search.add.common')}</h3>
                                <div class="flex flex-wrap gap-2">
                                    {#each promoted as entry (entry.name)}
                                        <Button type="button" variant="outline" size="sm" onclick={() => addFromPanel(entry)} data-test={`common-${entry.name}`}>
                                            {entry.label}
                                        </Button>
                                    {/each}
                                </div>
                            </div>
                        {/if}
                        {#each shownSections as section (section)}
                            <div class="space-y-1" data-test={`section-${section}`}>
                                <h3 class="text-xs font-semibold tracking-wider text-muted-foreground uppercase">{t(`criteria.section.${section}`)}</h3>
                                <div class="flex flex-wrap gap-2">
                                    {#each offered.filter((entry) => entry.section === section) as entry (entry.name)}
                                        <Button type="button" variant="outline" size="sm" onclick={() => addFromPanel(entry)} data-test={`add-${entry.name}`}>
                                            {entry.label}
                                        </Button>
                                    {/each}
                                </div>
                            </div>
                        {/each}
                    {/if}
                </div>
            </div>
        {/if}
    </section>
