<script lang="ts">
    // The columns and the sort order of a list (FR-LST-012 to FR-LST-016, ADR-0080 items 1 to 3):
    // columns in their order, each with an optional heading and width, and one to three sort
    // criteria, and the colour rule (FR-LST-017). An attribute the tenant no longer offers stays
    // visible until it is replaced.
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Grip } from '@/components/ui/grip';
    import { X } from '@/components/ui/icon';
    import { Input } from '@/components/ui/input';
    import { t } from '@/lib/i18n';
    import { moved, nextUnused } from '@/lib/lists';
    import type { OfferedColumn, ShownColumn, SortRow } from '@/lib/lists';

    let {
        offered,
        columns = $bindable(),
        sort = $bindable(),
        colours,
        colour,
        limits,
        errors = {},
        part = 'all',
    }: {
        offered: OfferedColumn[];
        columns: ShownColumn[];
        sort: SortRow[];
        /** The attributes a list may colour its bookings by. */
        colours: { name: string; label: string }[];
        /** The colour rule the list has; the field `colour` of the form carries the choice. */
        colour: string;
        limits: { columns: number; label: number; sorts: number };
        errors?: Record<string, string | undefined>;
        /** Which of the three parts the page puts here; the page may place them apart. */
        part?: 'all' | 'columns' | 'sort' | 'colour';
    } = $props();

    const WIDTHS = ['narrow', 'medium', 'wide'];
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    const sortable = $derived(offered.filter((column) => column.sortable));

    function known(list: OfferedColumn[], name: string): boolean {
        return list.some((column) => column.name === name);
    }

    function addColumn() {
        columns = [...columns, { a: nextUnused(offered, columns.map((column) => column.a)), label: '', width: '' }];
    }

    function addSort() {
        sort = [...sort, { a: nextUnused(sortable, sort.map((level) => level.a)), d: 'asc' }];
    }
</script>

{#if part === 'all' || part === 'columns'}
    <fieldset class="space-y-3" data-test="columns-editor">
        <legend class="text-base font-medium">{t('lists.columns.title')}</legend>
        <p class="text-sm text-muted-foreground">{t('lists.columns.description', { max: limits.columns })}</p>
        <InputError message={errors.columns} />
        <ol class="rounded-lg border border-border">
            {#each columns as column, position (position)}
                <li class="relative flex flex-wrap items-center gap-2 border-t border-border bg-background p-1.5 first:border-t-0" data-test="column-row">
                    <Grip
                        index={position}
                        count={columns.length}
                        label={t('lists.columns.move', { number: position + 1 })}
                        onmove={(from, to) => (columns = moved(columns, from, to))}
                        data-test="column-grip"
                    />
                    <select class="{field} w-44 max-w-full" bind:value={column.a} aria-label={t('lists.columns.attribute', { number: position + 1 })} data-test="column-attribute">
                        {#if !known(offered, column.a)}
                            <option value={column.a}>{t('lists.columns.not_offered', { name: column.a })}</option>
                        {/if}
                        {#each offered as entry (entry.name)}
                            <option value={entry.name}>{entry.label}</option>
                        {/each}
                    </select>
                    <Input
                        bind:value={column.label}
                        maxlength={limits.label}
                        autocomplete="off"
                        placeholder={t('lists.columns.label')}
                        aria-label={t('lists.columns.label')}
                        class="w-44 max-w-full"
                        data-test="column-label"
                    />
                    <select class={field} bind:value={column.width} aria-label={t('lists.columns.width')} data-test="column-width">
                        <option value="">{t('lists.columns.width.auto')}</option>
                        {#each WIDTHS as width (width)}
                            <option value={width}>{t(`lists.columns.width.${width}`)}</option>
                        {/each}
                    </select>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="ml-auto size-8"
                        aria-label={t('lists.columns.remove', { number: position + 1 })}
                        onclick={() => (columns = columns.filter((_, index) => index !== position))}
                        data-test="column-remove"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </Button>
                </li>
            {/each}
        </ol>
        <Button type="button" variant="outline" size="sm" disabled={columns.length >= limits.columns || offered.length === 0} onclick={addColumn} data-test="add-column">
            {t('lists.columns.add')}
        </Button>
    </fieldset>
{/if}

{#if part === 'all' || part === 'sort'}
    <fieldset class="space-y-3" data-test="sort-editor">
        <legend class="text-base font-medium">{t('lists.sort.title')}</legend>
        <p class="text-sm text-muted-foreground">{t('lists.sort.description', { max: limits.sorts })}</p>
        <InputError message={errors.sort} />
        <ol class="rounded-lg border border-border">
            {#each sort as level, position (position)}
                <li class="relative flex flex-wrap items-center gap-2 border-t border-border bg-background p-1.5 first:border-t-0" data-test="sort-row">
                    <Grip
                        index={position}
                        count={sort.length}
                        label={t('lists.sort.move', { number: position + 1 })}
                        onmove={(from, to) => (sort = moved(sort, from, to))}
                        data-test="sort-grip"
                    />
                    <select class="{field} w-44 max-w-full" bind:value={level.a} aria-label={t('lists.sort.attribute', { number: position + 1 })} data-test="sort-attribute">
                        {#if !known(sortable, level.a)}
                            <option value={level.a}>{t('lists.columns.not_offered', { name: level.a })}</option>
                        {/if}
                        {#each sortable as entry (entry.name)}
                            <option value={entry.name}>{entry.label}</option>
                        {/each}
                    </select>
                    <select class={field} bind:value={level.d} aria-label={t('lists.sort.direction')} data-test="sort-direction">
                        <option value="asc">{t('lists.sort.asc')}</option>
                        <option value="desc">{t('lists.sort.desc')}</option>
                    </select>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="ml-auto size-8"
                        aria-label={t('lists.sort.remove', { number: position + 1 })}
                        onclick={() => (sort = sort.filter((_, index) => index !== position))}
                        data-test="sort-remove"
                    >
                        <X class="size-4" aria-hidden="true" />
                    </Button>
                </li>
            {/each}
        </ol>
        <Button type="button" variant="outline" size="sm" disabled={sort.length >= limits.sorts || sortable.length === 0} onclick={addSort} data-test="add-sort">
            {t('lists.sort.add')}
        </Button>
    </fieldset>
{/if}

{#if part === 'all' || part === 'colour'}
    <fieldset class="space-y-3" data-test="colour-editor">
        <legend class="text-base font-medium">{t('lists.colour.title')}</legend>
        <p class="text-sm text-muted-foreground">{t('lists.colour.description')}</p>
        <label class="grid w-fit gap-1 text-sm">
            <span>{t('lists.colour.rule')}</span>
            <select name="colour" class={field} value={colour} data-test="colour-rule">
                <option value="default">{t('lists.colour.default')}</option>
                {#if colour !== 'default' && !colours.some((entry) => entry.name === colour)}
                    <option value={colour}>{t('lists.columns.not_offered', { name: colour })}</option>
                {/if}
                {#each colours as entry (entry.name)}
                    <option value={entry.name}>{entry.label}</option>
                {/each}
            </select>
        </label>
        <InputError message={errors.colour} />
    </fieldset>
{/if}
