<script module lang="ts">
    import { index } from '@/routes/lists';

    export const layout = {
        breadcrumbs: [{ title: 'lists.title', href: index() }],
    };
</script>

<script lang="ts">
    // The list catalogue (ADR-0079 item 7): every list the reader may see under its group, each
    // group foldable, narrowed by a search on names, with what the reader marks and the actions on
    // several lists at once. Archived lists wait behind a switch (ADR-0068).
    import { Link, router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import TrafficLightDialog from '@/components/lists/TrafficLightDialog.svelte';
    import TrafficLightMarker from '@/components/lists/TrafficLightMarker.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t, tc } from '@/lib/i18n';
    import { archivedCount, collapsedGroups, rememberCollapsed, shownGroups, toggled } from '@/lib/lists';
    import type { CatalogueGroup, CatalogueList } from '@/lib/lists';
    import type { LightCondition, LightLimits } from '@/lib/lights';
    import { bulk, create, mark, show } from '@/routes/lists';
    import { destroy as removeLight, update as keepLight } from '@/routes/lists/light';

    let {
        groups,
        fallback,
        lightDefaults,
        lightLimits,
    }: {
        groups: CatalogueGroup[];
        /** The list the reader's views use while they have no main list, by name. */
        fallback: string | null;
        lightDefaults: LightCondition[];
        lightLimits: LightLimits;
    } = $props();

    let term = $state('');
    let showArchived = $state(false);
    let collapsed = $state<number[]>([]);
    let selected = $state<number[]>([]);
    let confirming = $state(false);
    // The list whose traffic light is in the dialog, read from the page so that it follows a reload.
    let lit = $state<number | null>(null);
    let lightErrors = $state<Record<string, string>>({});

    const archived = $derived(archivedCount(groups));
    const shown = $derived(shownGroups(groups, term, showArchived));
    // Only what is on the page can be acted on: a list hidden by the search is not selected.
    const chosen = $derived(
        shown.flatMap((group) => group.lists.filter((list) => selected.includes(list.id)).map((list) => list.id)),
    );

    const litList = $derived(groups.flatMap((group) => group.lists).find((list) => list.id === lit) ?? null);

    onMount(() => {
        collapsed = collapsedGroups(window.sessionStorage);
    });

    function fold(ids: number[]) {
        collapsed = ids;
        rememberCollapsed(window.sessionStorage, ids);
    }

    function favour(list: CatalogueList) {
        router.post(mark(list.id).url, { favourite: !list.favourite }, { preserveScroll: true });
    }

    function act(action: 'favourite' | 'unfavourite' | 'delete') {
        router.post(
            bulk().url,
            { action, lists: chosen },
            {
                preserveScroll: true,
                onFinish: () => {
                    confirming = false;
                    selected = [];
                },
            },
        );
    }

    function light(list: CatalogueList) {
        lightErrors = {};
        lit = list.id;
    }
</script>

<AppHead title={t('lists.title')} />

<div class="max-w-6xl space-y-6 p-4">
    <Heading level={1} title={t('lists.title')} description={t('lists.description')} />

    {#if fallback !== null}
        <p class="text-sm text-muted-foreground" data-test="main-list-fallback">{t('lists.fallback', { name: fallback })}</p>
    {/if}

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="grid gap-1">
            <Label for="list-search">{t('lists.search')}</Label>
            <Input id="list-search" type="search" bind:value={term} autocomplete="off" class="w-72 max-w-full" data-test="list-search" />
        </div>
        <div class="flex flex-wrap items-center gap-3">
            {#if archived > 0 || showArchived}
                <label class="flex items-center gap-2 text-sm">
                    {t('lists.show_archived', { count: String(archived) })}
                    <Switch bind:checked={showArchived} data-test="show-archived" />
                </label>
            {/if}
            <Button type="button" variant="outline" size="sm" onclick={() => fold([])} data-test="expand-all">
                {t('lists.expand_all')}
            </Button>
            <Button type="button" variant="outline" size="sm" onclick={() => fold(groups.map((group) => group.id))} data-test="collapse-all">
                {t('lists.collapse_all')}
            </Button>
            <Button type="button" onclick={() => router.visit(create().url)} data-test="add-list">{t('lists.add')}</Button>
        </div>
    </div>

    {#if chosen.length > 0}
        <div class="flex flex-wrap items-center gap-3 rounded-lg border border-border p-3" role="group" aria-label={t('lists.bulk.title')} data-test="bulk-actions">
            <span class="text-sm" aria-live="polite">{tc('lists.bulk.selected', chosen.length)}</span>
            <Button type="button" variant="outline" size="sm" onclick={() => act('favourite')} data-test="bulk-favourite">
                {t('lists.favourite.add')}
            </Button>
            <Button type="button" variant="outline" size="sm" onclick={() => act('unfavourite')} data-test="bulk-unfavourite">
                {t('lists.favourite.remove')}
            </Button>
            <Button type="button" variant="outline" size="sm" onclick={() => (confirming = true)} data-test="bulk-delete">
                {t('lists.delete')}
            </Button>
        </div>
    {/if}

    {#if shown.length === 0}
        <p class="text-sm text-muted-foreground" data-test="no-lists">{t('lists.none')}</p>
    {/if}

    {#each shown as group (group.id)}
        <details
            class="rounded-lg border border-border"
            open={!collapsed.includes(group.id)}
            ontoggle={(event) => {
                const folded = !event.currentTarget.open;

                if (folded !== collapsed.includes(group.id)) {
                    fold(toggled(collapsed, group.id, folded));
                }
            }}
            data-test="list-group"
        >
            <summary class="min-h-6 cursor-pointer p-3 text-base font-medium">
                {group.name}
                <span class="text-sm font-normal text-muted-foreground">({group.lists.length})</span>
            </summary>
            <div class="overflow-x-auto border-t border-border px-3">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">{group.name}</caption>
                    <thead class="border-b border-border">
                        <tr>
                            <th scope="col" class="py-2 pr-3 font-medium"><span class="sr-only">{t('lists.column.select')}</span></th>
                            <th scope="col" class="py-2 pr-4 font-medium">{t('lists.column.list')}</th>
                            <th scope="col" class="py-2 pr-4 font-medium">{t('search.kinds')}</th>
                            <th scope="col" class="py-2 pr-4 text-right font-medium">{t('lists.column.hits')}</th>
                            <th scope="col" class="py-2 pr-4 font-medium">{t('lists.light.action')}</th>
                            <th scope="col" class="py-2 pr-4 font-medium">{t('lists.column.changed')}</th>
                            <th scope="col" class="py-2 pr-4 font-medium">{t('lists.field.owner')}</th>
                            <th scope="col" class="py-2 font-medium">{t('lists.column.marks')}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        {#each group.lists as list (list.id)}
                            <tr data-test="catalogue-list">
                                <td class="py-2 pr-3 align-top">
                                    <label class="flex size-6 items-center justify-center">
                                        <input
                                            type="checkbox"
                                            checked={selected.includes(list.id)}
                                            onchange={(event) => (selected = toggled(selected, list.id, event.currentTarget.checked))}
                                            data-test="select-list"
                                        />
                                        <span class="sr-only">{t('lists.select', { name: list.name })}</span>
                                    </label>
                                </td>
                                <td class="py-2 pr-4 align-top">
                                    <Link href={show(list.id)} class="inline-flex min-h-6 items-center font-medium underline underline-offset-4" data-test="open-list">
                                        {list.name}
                                    </Link>
                                    {#if list.description}
                                        <p class="text-muted-foreground">{list.description}</p>
                                    {/if}
                                    <div class="mt-1 flex flex-wrap gap-1 empty:hidden">
                                        {#if list.builtIn}
                                            <StatusBadge label={t('lists.badge.built_in')} tone="neutral" />
                                        {/if}
                                        {#if list.visibility !== 'all_users'}
                                            <StatusBadge label={t(`lists.visibility.${list.visibility}`)} tone="info" />
                                        {/if}
                                        {#if list.hidden}
                                            <StatusBadge label={t('lists.badge.hidden')} tone="warning" />
                                        {/if}
                                        {#if list.archived}
                                            <StatusBadge label={t('lists.badge.archived')} tone="neutral" />
                                        {/if}
                                    </div>
                                </td>
                                <td class="py-2 pr-4 align-top">{list.kinds.map((kind) => t(`bookings.kind.${kind}`)).join(', ')}</td>
                                <td class="py-2 pr-4 text-right align-top tabular-nums" data-test="list-hits">
                                    {#if list.count === null}
                                        <span class="text-muted-foreground">{t('lists.hits.unknown')}</span>
                                    {:else}
                                        {list.count}
                                    {/if}
                                </td>
                                <td class="py-2 pr-4 align-top" data-test="list-light">
                                    {#if list.light?.state?.shown}
                                        <TrafficLightMarker state={list.light.state} />
                                    {/if}
                                </td>
                                <td class="py-2 pr-4 align-top whitespace-nowrap">{list.changed === null ? '' : formatDateTime(list.changed, formatting())}</td>
                                <td class="py-2 pr-4 align-top">{list.owner ?? ''}</td>
                                <td class="py-2 align-top">
                                    <div class="flex flex-wrap items-center gap-2">
                                        {#if list.main}
                                            <StatusBadge label={t('lists.badge.main')} tone="success" />
                                        {/if}
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            aria-pressed={list.favourite}
                                            onclick={() => favour(list)}
                                            data-test="toggle-favourite"
                                        >
                                            {list.favourite ? t('lists.favourite.remove') : t('lists.favourite.add')}
                                            <span class="sr-only">: {list.name}</span>
                                        </Button>
                                        <Button type="button" variant="outline" size="sm" onclick={() => light(list)} data-test="edit-light">
                                            {t('lists.light.action')}
                                            <span class="sr-only">: {list.name}</span>
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        </details>
    {/each}
</div>

<Dialog open={confirming} onOpenChange={(value: boolean) => (confirming = value)}>
    <DialogContent class="max-w-md">
        <DialogTitle>{t('lists.delete.title')}</DialogTitle>
        <DialogDescription><span data-test="delete-count">{tc('lists.delete.confirm', chosen.length)}</span></DialogDescription>
        <DialogFooter>
            <Button type="button" variant="outline" onclick={() => (confirming = false)}>{t('common.cancel')}</Button>
            <Button type="button" variant="destructive" onclick={() => act('delete')} data-test="confirm-delete">{t('lists.delete')}</Button>
        </DialogFooter>
    </DialogContent>
</Dialog>

<TrafficLightDialog
    open={litList !== null}
    onOpenChange={(value: boolean) => (lit = value ? lit : null)}
    name={litList?.name ?? ''}
    light={litList?.light ?? null}
    defaults={lightDefaults}
    limits={lightLimits}
    errors={lightErrors}
    onsave={(data) =>
        lit !== null &&
        router.put(keepLight(lit).url, data, {
            preserveScroll: true,
            onSuccess: () => (lit = null),
            onError: (errors) => (lightErrors = errors),
        })}
    onremove={() => lit !== null && router.delete(removeLight(lit).url, { preserveScroll: true, onSuccess: () => (lit = null) })}
/>
