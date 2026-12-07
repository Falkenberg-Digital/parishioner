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
    import Heading from '@/components/Heading.svelte';
    import DefinitionView from '@/components/lists/DefinitionView.svelte';
    import ResultTable from '@/components/lists/ResultTable.svelte';
    import TrafficLightDialog from '@/components/lists/TrafficLightDialog.svelte';
    import TrafficLightMarker from '@/components/lists/TrafficLightMarker.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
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
    <Heading level={1} title={list.name} description={list.description ?? ''} />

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
        <p data-test="own-light"><TrafficLightMarker state={list.light.state} /></p>
    {/if}

    <dl class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
        <div class="flex gap-2">
            <dt class="text-muted-foreground">{t('lists.field.group')}</dt>
            <dd>{list.group}</dd>
        </div>
        {#if list.owner !== null}
            <div class="flex gap-2">
                <dt class="text-muted-foreground">{t('lists.field.owner')}</dt>
                <dd>{list.owner}</dd>
            </div>
        {/if}
        {#if list.changed !== null}
            <div class="flex gap-2">
                <dt class="text-muted-foreground">{t('lists.column.changed')}</dt>
                <dd>{formatDateTime(list.changed, formatting())}</dd>
            </div>
        {/if}
    </dl>

    <div class="flex flex-wrap gap-2" data-test="list-actions">
        <Button type="button" variant="outline" aria-pressed={list.favourite} onclick={() => post(mark(list.id).url, { favourite: !list.favourite })} data-test="toggle-favourite">
            {list.favourite ? t('lists.favourite.remove') : t('lists.favourite.add')}
        </Button>
        <Button type="button" variant="outline" aria-pressed={list.main} onclick={() => post(mark(list.id).url, { main: !list.main })} data-test="toggle-main">
            {list.main ? t('lists.main.unset') : t('lists.main.set')}
        </Button>
        <Button
            type="button"
            variant="outline"
            onclick={() => {
                lightErrors = {};
                lighting = true;
            }}
            data-test="edit-light"
        >
            {t('lists.light.action')}
        </Button>
        {#if list.changeable && list.readable}
            <Button type="button" variant="outline" onclick={() => router.visit(edit(list.id).url)} data-test="edit-list">{t('common.edit')}</Button>
        {/if}
        {#if list.readable}
            <Button type="button" variant="outline" onclick={() => post(duplicate(list.id).url)} data-test="duplicate-list">{t('lists.duplicate')}</Button>
        {/if}
        {#if list.changeable}
            <Button type="button" variant="outline" onclick={() => post(setState(list.id).url, { archived: !list.archived })} data-test="archive-list">
                {list.archived ? t('lists.restore') : t('lists.archive')}
            </Button>
        {/if}
        {#if administers && list.builtIn}
            <Button type="button" variant="outline" onclick={() => post(setState(list.id).url, { hidden: !list.hidden })} data-test="hide-list">
                {list.hidden ? t('lists.unhide') : t('lists.hide')}
            </Button>
        {/if}
        {#if list.changeable}
            <Button type="button" variant="ghost" class="text-destructive-foreground" onclick={() => (confirming = true)} data-test="delete-list">
                {t('lists.delete')}
            </Button>
        {/if}
    </div>

    <section class="space-y-2" aria-labelledby="list-definition">
        <h2 id="list-definition" class="text-base font-medium">{t('lists.definition.title')}</h2>
        {#if !list.readable}
            <p role="alert" class="text-sm text-destructive" data-test="list-unreadable">{t('lists.unreadable')}</p>
        {:else}
            {#if problems.length > 0}
                <p role="alert" class="text-sm text-destructive" data-test="list-invalid">{t('lists.invalid')}</p>
            {/if}
            <DefinitionView {criteria} {choices} kinds={list.kinds} rows={list.rows} {problems} />
        {/if}
    </section>

    {#if result !== null}
        <section class="space-y-3" aria-labelledby="list-result">
            <h2 id="list-result" class="text-base font-medium">{t('search.result.title')}</h2>
            <ResultTable {result} {view} {address} columns={(names) => router.put(keepColumns(list.id).url, { columns: names }, { preserveScroll: true })} />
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
