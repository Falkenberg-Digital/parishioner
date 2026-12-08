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
        import TrafficLightDialog from '@/components/lists/TrafficLightDialog.svelte';
    import TrafficLightMarker from '@/components/lists/TrafficLightMarker.svelte';
    import { Button } from '@/components/ui/button';
    import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
    import { Check, ChevronDown, ChevronRight, Ellipsis, Plus, Star } from '@/components/ui/icon';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
        import { StatusBadge } from '@/components/ui/status-badge';
        import { formatDateTime, formatting } from '@/lib/format';
    import { t, tc } from '@/lib/i18n';
    import { archivedCount, collapsedGroups, rememberCollapsed, shownGroups, toggled } from '@/lib/lists';
    import type { CatalogueGroup, CatalogueList } from '@/lib/lists';
    import type { LightCondition, LightLimits } from '@/lib/lights';
    import { bulk, create, duplicate, mark, show } from '@/routes/lists';
    import { index as feedsOf } from '@/routes/lists/feeds';
    import { destroy as removeLight, update as keepLight } from '@/routes/lists/light';

    let {
        groups: filed,
        channels = [],
        fallback,
        lightDefaults,
        lightLimits,
    }: {
        groups: CatalogueGroup[];
        /** The active print channels with lists, each a section after the groups (FR-PUB-054); a list stands under its group too. */
        channels?: CatalogueGroup[];
        /** The list the reader's views use while they have no main list, by name. */
        fallback: string | null;
        lightDefaults: LightCondition[];
        lightLimits: LightLimits;
    } = $props();

    // A print channel's section has a negative number, so that it is folded apart from the groups.
    const groups = $derived([
        ...filed,
        ...channels.map((channel) => ({ ...channel, id: -channel.id, name: t('lists.channel_section', { name: channel.name }) })),
    ]);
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
    const chosen = $derived([
        ...new Set(shown.flatMap((group) => group.lists.filter((list) => selected.includes(list.id)).map((list) => list.id))),
    ]);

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

    function post(url: string, data: Record<string, boolean> = {}) {
        router.post(url, data, { preserveScroll: true });
    }

    const everyGroupFolded = $derived(shown.length > 0 && shown.every((group) => collapsed.includes(group.id)));
    const allChosen = $derived(chosen.length > 0 && chosen.length === new Set(shown.flatMap((group) => group.lists.map((list) => list.id))).size);

    function selectAll(on: boolean) {
        selected = on ? [...new Set(shown.flatMap((group) => group.lists.map((list) => list.id)))] : [];
    }

    function light(list: CatalogueList) {
        lightErrors = {};
        lit = list.id;
    }
</script>

<AppHead title={t('lists.title')} />

<div class="max-w-6xl space-y-3 p-4">
    <div class="flex flex-wrap items-center gap-2">
        <h1 class="mr-auto text-xl font-semibold tracking-tight">{t('lists.title')}</h1>
        <Input
            type="search"
            bind:value={term}
            autocomplete="off"
            placeholder={t('lists.search_placeholder')}
            aria-label={t('lists.search')}
            class="w-64 max-w-full"
            data-test="list-search"
        />
        <Button
            type="button"
            variant="outline"
            onclick={() => fold(everyGroupFolded ? [] : groups.map((group) => group.id))}
            data-test="toggle-all"
        >
            {everyGroupFolded ? t('lists.expand_all') : t('lists.collapse_all')}
        </Button>
        {#if archived > 0 || showArchived}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    {#snippet children(props)}
                        <Button {...props} variant="outline" size="icon" aria-label={t('lists.more')} data-test="list-options">
                            <Ellipsis class="size-4" aria-hidden="true" />
                        </Button>
                    {/snippet}
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem onSelect={() => (showArchived = !showArchived)} data-test="show-archived">
                        <Check class={showArchived ? 'size-4' : 'size-4 opacity-0'} aria-hidden="true" />
                        {t('lists.show_archived', { count: String(archived) })}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        {/if}
        <Button type="button" onclick={() => router.visit(create().url)} data-test="add-list">
            <Plus class="size-4" aria-hidden="true" />
            {t('lists.add')}
        </Button>
    </div>

    {#if fallback !== null}
        <p class="text-sm text-muted-foreground" data-test="main-list-fallback">{t('lists.fallback', { name: fallback })}</p>
    {/if}

    {#if chosen.length > 0}
        <div class="flex flex-wrap items-center gap-3 rounded-lg bg-foreground px-3 py-1.5 text-background" role="group" aria-label={t('lists.bulk.title')} data-test="bulk-actions">
            <span class="mr-auto text-sm" aria-live="polite">{tc('lists.bulk.selected', chosen.length)}</span>
            <Button type="button" variant="outline" size="sm" class="text-foreground" onclick={() => act('favourite')} data-test="bulk-favourite">
                {t('lists.favourite.add')}
            </Button>
            <Button type="button" variant="outline" size="sm" class="text-foreground" onclick={() => act('unfavourite')} data-test="bulk-unfavourite">
                {t('lists.favourite.remove')}
            </Button>
            <Button type="button" variant="outline" size="sm" class="text-foreground" onclick={() => (confirming = true)} data-test="bulk-delete">
                {t('lists.delete')}
            </Button>
        </div>
    {/if}

    {#if shown.length === 0}
        <p class="text-sm text-muted-foreground" data-test="no-lists">{t('lists.none')}</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{t('lists.title')}</caption>
                <thead class="border-b border-border">
                    <tr>
                        <th scope="col" class="w-8 py-2 pr-2 font-medium">
                            <label class="flex size-6 items-center justify-center">
                                <input type="checkbox" checked={allChosen} onchange={(event) => selectAll(event.currentTarget.checked)} data-test="select-all" />
                                <span class="sr-only">{t('lists.select_all')}</span>
                            </label>
                        </th>
                        <th scope="col" class="w-10 py-2 pr-2 font-medium"><span class="sr-only">{t('lists.column.favourite')}</span></th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('lists.column.list')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('search.kinds')}</th>
                        <th scope="col" class="py-2 pr-4 text-right font-medium">{t('lists.column.hits')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('lists.light.action')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('lists.column.changed')}</th>
                        <th scope="col" class="w-10 py-2 font-medium"><span class="sr-only">{t('lists.column.actions')}</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each shown as group (group.id)}
                        {@const folded = collapsed.includes(group.id)}
                        <tr class="border-y border-border bg-muted/50">
                            <td colspan="8" class="p-0">
                                <button
                                    type="button"
                                    class="flex min-h-8 w-full items-center gap-1.5 px-2 text-left font-medium"
                                    aria-expanded={!folded}
                                    onclick={() => fold(toggled(collapsed, group.id, !folded))}
                                    data-test="list-group"
                                >
                                    {#if folded}
                                        <ChevronRight class="size-4" aria-hidden="true" />
                                    {:else}
                                        <ChevronDown class="size-4" aria-hidden="true" />
                                    {/if}
                                    {group.name}
                                    <span class="text-sm font-normal text-muted-foreground">({group.lists.length})</span>
                                </button>
                            </td>
                        </tr>
                        {#if !folded}
                            {#each group.lists as list (list.id)}
                                <tr class="border-b border-border" data-test="catalogue-list">
                                    <td class="py-2 pr-2 align-top">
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
                                    <td class="py-1 pr-2 align-top">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            class="size-8"
                                            aria-pressed={list.favourite}
                                            aria-label={`${list.favourite ? t('lists.favourite.remove') : t('lists.favourite.add')}: ${list.name}`}
                                            onclick={() => favour(list)}
                                            data-test="toggle-favourite"
                                        >
                                            <Star class={list.favourite ? 'size-4 fill-current' : 'size-4 text-muted-foreground'} aria-hidden="true" />
                                        </Button>
                                    </td>
                                    <td class="py-2 pr-4 align-top">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <Link href={show(list.id)} class="inline-flex min-h-6 items-center font-medium underline-offset-4 hover:underline" data-test="open-list">
                                                {list.name}
                                            </Link>
                                            {#if list.main}
                                                <StatusBadge label={t('lists.badge.main')} tone="success" />
                                            {/if}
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
                                        {#if list.description}
                                            <p class="text-muted-foreground">{list.description}</p>
                                        {/if}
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
                                        {:else}
                                            <span class="text-muted-foreground" aria-hidden="true">–</span>
                                        {/if}
                                    </td>
                                    <td class="py-2 pr-4 align-top text-muted-foreground">
                                        {#if list.owner !== null || list.changed !== null}
                                            {[list.owner, list.changed === null ? null : formatDateTime(list.changed, formatting())].filter(Boolean).join(' · ')}
                                        {:else}
                                            –
                                        {/if}
                                    </td>
                                    <td class="py-1 align-top">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                {#snippet children(props)}
                                                    <Button
                                                        {...props}
                                                        variant="ghost"
                                                        size="icon"
                                                        class="size-8"
                                                        aria-label={t('lists.row_actions', { name: list.name })}
                                                        data-test="list-menu"
                                                    >
                                                        <Ellipsis class="size-4" aria-hidden="true" />
                                                    </Button>
                                                {/snippet}
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem onSelect={() => light(list)} data-test="edit-light">
                                                    {t('lists.light.action')}
                                                </DropdownMenuItem>
                                                <DropdownMenuItem onSelect={() => post(mark(list.id).url, { main: !list.main })} data-test="toggle-main">
                                                    {list.main ? t('lists.main.unset') : t('lists.main.set')}
                                                </DropdownMenuItem>
                                                {#if list.count !== null}
                                                    <DropdownMenuItem onSelect={() => post(duplicate(list.id).url)} data-test="duplicate-list">
                                                        {t('lists.duplicate')}
                                                    </DropdownMenuItem>
                                                    {#if !list.archived}
                                                        <!-- A calendar feed of the list (FR-LST-037 criterion 1). -->
                                                        <DropdownMenuItem onSelect={() => router.visit(feedsOf(list.id).url)} data-test="subscribe-list">
                                                            {t('feeds.subscribe_list')}
                                                        </DropdownMenuItem>
                                                    {/if}
                                                {/if}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </td>
                                </tr>
                            {/each}
                        {/if}
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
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
