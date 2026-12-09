<script module lang="ts">
    import { index } from '@/routes/lists';

    export const layout = {
        breadcrumbs: [{ title: 'lists.title', href: index() }],
    };
</script>

<script lang="ts">
    // A saved list (ADR-0079 item 9): what it is, its definition in words and its result in the
    // result view (ADR-0080), with what the reader may do with it.
    import { router } from '@inertiajs/svelte';
    import type { ComponentProps } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import DefinitionView from '@/components/lists/DefinitionView.svelte';
    import ResultTable from '@/components/lists/ResultTable.svelte';
    import TrafficLightDialog from '@/components/lists/TrafficLightDialog.svelte';
    import TrafficLightMarker from '@/components/lists/TrafficLightMarker.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
    import { ChevronDown, Star } from '@/components/ui/icon';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import type { LightCondition, LightLimits, ListLight } from '@/lib/lights';
    import { joined, viewQuery } from '@/lib/results';
    import type { ViewState } from '@/lib/results';
    import type { Choice, SearchCriterion, SearchRow } from '@/lib/search';
    import { destroy, duplicate, edit, mark, show, state as setState,
        columns as keepColumns,
    } from '@/routes/lists';
    import { create as exportOf } from '@/routes/lists/export';
    import { index as feedsOf } from '@/routes/lists/feeds';
    import { destroy as removeLight, update as keepLight } from '@/routes/lists/light';

    let {
        criteria,
        choices,
        list,
        problems,
        view,
        result,
        administers,
        lightDefaults,
        lightLimits,
    }: {
        criteria: SearchCriterion[];
        choices: Record<string, Choice[]>;
        list: {
            id: number;
            name: string;
            description: string | null;
            group: string;
            printChannel?: string | null;
            visibility: string;
            owner: string | null;
            changed: number | null;
            builtIn: boolean;
            hidden: boolean;
            archived: boolean;
            changeable: boolean;
            kinds: string[];
            rows: SearchRow[];
            /** False when the stored definition cannot be read at all. */
            readable: boolean;
            favourite: boolean;
            main: boolean;
            /** The reader's own traffic light on the list (FR-LST-071). */
            light: ListLight | null;
        };
        problems: { row: number | null; fault: string; message: string }[];
        view: ViewState;
        result: ComponentProps<typeof ResultTable>['result'];
        administers: boolean;
        lightDefaults: LightCondition[];
        lightLimits: LightLimits;
    } = $props();

    let confirming = $state(false);
    let lighting = $state(false);
    let lightErrors = $state<Record<string, string>>({});

    function address(next: ViewState): string {
        return joined(show(list.id).url, viewQuery(next));
    }

    function post(url: string, data: Record<string, boolean> = {}) {
        router.post(url, data, { preserveScroll: true });
    }
</script>

<AppHead title={list.name} />

<div class="max-w-7xl space-y-4 p-4">
    <header class="space-y-1">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold tracking-tight">{list.name}</h1>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-pressed={list.favourite}
                    aria-label={list.favourite ? t('lists.favourite.remove') : t('lists.favourite.add')}
                    onclick={() => post(mark(list.id).url, { favourite: !list.favourite })}
                    data-test="toggle-favourite"
                >
                    <Star class={list.favourite ? 'size-5 fill-current' : 'size-5'} aria-hidden="true" />
                </Button>
                <div class="flex flex-wrap gap-1" data-test="list-badges">
                    {#if list.builtIn}
                        <StatusBadge label={t('lists.badge.built_in')} tone="neutral" />
                    {/if}
                    <StatusBadge label={t(`lists.visibility.${list.visibility}`)} tone="info" />
                    {#if list.hidden}
                        <StatusBadge label={t('lists.badge.hidden')} tone="warning" />
                    {/if}
                    {#if list.archived}
                        <StatusBadge label={t('lists.badge.archived')} tone="neutral" />
                    {/if}
                    {#if list.main}
                        <StatusBadge label={t('lists.badge.main')} tone="success" />
                    {/if}
                </div>
                {#if list.light?.state}
                    <span data-test="own-light"><TrafficLightMarker state={list.light.state} /></span>
                {/if}
            </div>
            <div class="flex items-center gap-2" data-test="list-actions">
                {#if list.changeable && list.readable}
                    <Button type="button" variant="outline" onclick={() => router.visit(edit(list.id).url)} data-test="edit-list">{t('common.edit')}</Button>
                {/if}
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        {#snippet children(props)}
                            <Button {...props} variant="outline" data-test="more-actions">
                                {t('lists.more')}
                                <ChevronDown class="size-4" aria-hidden="true" />
                            </Button>
                        {/snippet}
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem
                            onSelect={() => {
                                lightErrors = {};
                                lighting = true;
                            }}
                            data-test="edit-light"
                        >
                            {t('lists.light.action')}
                        </DropdownMenuItem>
                        <DropdownMenuItem onSelect={() => post(mark(list.id).url, { main: !list.main })} data-test="toggle-main">
                            {list.main ? t('lists.main.unset') : t('lists.main.set')}
                        </DropdownMenuItem>
                        {#if list.readable}
                            <DropdownMenuItem onSelect={() => post(duplicate(list.id).url)} data-test="duplicate-list">{t('lists.duplicate')}</DropdownMenuItem>
                        {/if}
                        {#if list.changeable}
                            <DropdownMenuItem onSelect={() => post(setState(list.id).url, { archived: !list.archived })} data-test="archive-list">
                                {list.archived ? t('lists.restore') : t('lists.archive')}
                            </DropdownMenuItem>
                        {/if}
                        {#if administers && list.builtIn}
                            <DropdownMenuItem onSelect={() => post(setState(list.id).url, { hidden: !list.hidden })} data-test="hide-list">
                                {list.hidden ? t('lists.unhide') : t('lists.hide')}
                            </DropdownMenuItem>
                        {/if}
                        {#if list.changeable}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem class="text-destructive-foreground" onSelect={() => (confirming = true)} data-test="delete-list">
                                {t('lists.delete')}
                            </DropdownMenuItem>
                        {/if}
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>
        {#if list.description}
            <p class="text-sm text-muted-foreground">{list.description}</p>
        {/if}
        <dl class="flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-muted-foreground">
            <div class="flex gap-1.5">
                <dt>{t('lists.field.group')}</dt>
                <dd class="text-foreground">{list.group}</dd>
            </div>
            {#if list.printChannel}
                <div class="flex gap-1.5" data-test="list-print-channel">
                    <dt>{t('lists.field.print_channel')}</dt>
                    <dd class="text-foreground">{list.printChannel}</dd>
                </div>
            {/if}
            {#if list.owner !== null}
                <div class="flex gap-1.5">
                    <dt>{t('lists.field.owner')}</dt>
                    <dd class="text-foreground">{list.owner}</dd>
                </div>
            {/if}
            {#if list.changed !== null}
                <div class="flex gap-1.5">
                    <dt>{t('lists.column.changed')}</dt>
                    <dd class="text-foreground">{formatDateTime(list.changed, formatting())}</dd>
                </div>
            {/if}
        </dl>
    </header>

    <section aria-labelledby="list-definition">
        <details open={!list.readable || problems.length > 0} data-test="list-definition">
            <summary class="cursor-pointer text-sm text-muted-foreground">
                <h2 id="list-definition" class="inline text-sm font-normal">{t('lists.definition.title')}</h2>
            </summary>
            <div class="space-y-2 pt-2">
                {#if !list.readable}
                    <p role="alert" class="text-sm text-destructive" data-test="list-unreadable">{t('lists.unreadable')}</p>
                {:else}
                    {#if problems.length > 0}
                        <p role="alert" class="text-sm text-destructive" data-test="list-invalid">{t('lists.invalid')}</p>
                    {/if}
                    <DefinitionView {criteria} {choices} kinds={list.kinds} rows={list.rows} {problems} />
                {/if}
            </div>
        </details>
    </section>

    {#if result !== null}
        <section class="space-y-3" aria-labelledby="list-result">
            <h2 id="list-result" class="sr-only">{t('search.result.title')}</h2>
            <ResultTable {result} {view} {address} feeds={list.archived ? null : feedsOf(list.id).url} exports={joined(exportOf(list.id).url, viewQuery(view))} columns={(names) => router.put(keepColumns(list.id).url, { columns: names }, { preserveScroll: true })} />
        </section>
    {/if}
</div>

<Dialog open={confirming} onOpenChange={(value: boolean) => (confirming = value)}>
    <DialogContent class="max-w-md">
        <DialogTitle>{t('lists.delete.title')}</DialogTitle>
        <DialogDescription>{t('lists.delete.one', { name: list.name })}</DialogDescription>
        <DialogFooter>
            <Button type="button" variant="outline" onclick={() => (confirming = false)}>{t('common.cancel')}</Button>
            <Button type="button" variant="destructive" onclick={() => router.delete(destroy(list.id).url)} data-test="confirm-delete">{t('lists.delete')}</Button>
        </DialogFooter>
    </DialogContent>
</Dialog>

<TrafficLightDialog
    bind:open={lighting}
    name={list.name}
    light={list.light}
    defaults={lightDefaults}
    limits={lightLimits}
    errors={lightErrors}
    onsave={(data) =>
        router.put(keepLight(list.id).url, data, {
            preserveScroll: true,
            onSuccess: () => (lighting = false),
            onError: (errors) => (lightErrors = errors),
        })}
    onremove={() => router.delete(removeLight(list.id).url, { preserveScroll: true, onSuccess: () => (lighting = false) })}
/>
