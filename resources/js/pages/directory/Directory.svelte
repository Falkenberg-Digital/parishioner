<script module lang="ts">
    import { index } from '@/routes/people';

    export const layout = {
        breadcrumbs: [{ title: 'directory.title', href: index() }],
    };
</script>

<script lang="ts">
    // The directory (FR-DIR-016 to FR-DIR-022, ADR-0092): three views with one column set, sorting,
    // narrowing and pages. The whole view is in the address; a typed name or function is kept on the
    // server under an opaque key, so that the address carries no personal data (FR-DIR-034).
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import PersonCells from '@/components/directory/PersonCells.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { SegmentedControl } from '@/components/ui/segmented-control';
    import { directoryAddress, groupMail, type DirectoryState, type DirectoryRow } from '@/lib/directory';
    import { t } from '@/lib/i18n';
    import { create, narrow } from '@/routes/people';

    type Group = {
        id: number;
        name: string;
        parent: number | null;
        parish: number | null;
        active: boolean;
        members: number;
        children: number;
        people: DirectoryRow[] | null;
        addresses: string[];
    };

    let {
        view,
        sort,
        descending,
        group,
        size,
        sizes,
        open,
        narrowing,
        columns,
        people,
        groups,
        parishes,
        mayMaintain,
    }: {
        view: string;
        sort: string;
        descending: boolean;
        group: number | null;
        size: number;
        sizes: number[];
        open: number[];
        narrowing: { key: string; name: string; function: string } | null;
        columns: string[];
        people: { rows: DirectoryRow[]; total: number; page: number; lastPage: number } | null;
        groups: Group[];
        parishes: { id: number; name: string; active: boolean }[];
        mayMaintain: boolean;
    } = $props();

    const current = $derived<DirectoryState>({ view, sort, descending, group, size, open, page: people?.page ?? 1, narrowing: narrowing?.key ?? null });
    const visit = (changes: Partial<DirectoryState>): void => router.visit(directoryAddress({ ...current, page: 1, ...changes }), { preserveScroll: true });

    let name = $state('');
    let role = $state('');
    $effect.pre(() => {
        name = narrowing?.name ?? '';
        role = narrowing?.function ?? '';
    });

    function narrowTo(event: SubmitEvent): void {
        event.preventDefault();
        router.post(narrow().url, { name, function: role, keep: { view, sort, desc: descending ? '1' : '', group: group === null ? '' : String(group), size: String(size), open: open.join(',') } });
    }

    function clear(): void {
        name = '';
        role = '';
        visit({ narrowing: null, group: null });
    }

    function sortBy(key: string): void {
        visit({ sort: key, descending: sort === key ? !descending : false });
    }

    function toggle(id: number): void {
        visit({ open: open.includes(id) ? open.filter((other) => other !== id) : [...open, id], page: current.page });
    }

    const views = $derived([
        { value: 'alphabetical', label: t('directory.view.alphabetical') },
        { value: 'grouped', label: t('directory.view.grouped') },
        { value: 'archive', label: t('directory.view.archive') },
    ]);
    const sortable: Record<string, string> = { number: 'number', name: 'last_name', function: 'function' };
    const parishName = (id: number | null): string => (id === null ? t('directory.whole_tenant') : (parishes.find((parish) => parish.id === id)?.name ?? ''));
    const depth = (entry: Group): number => {
        let level = 0;
        for (let parent = entry.parent; parent !== null; parent = groups.find((other) => other.id === parent)?.parent ?? null) {
            level++;
        }
        return level;
    };
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead title={t('directory.title')} />

<div class="space-y-6 p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <Heading level={1} title={t('directory.title')} description={t('directory.description')} />
        {#if mayMaintain}
            <Button asChild>
                    {#snippet children(props)}<Link href={create().url} class={props.class} data-test="add-person">{t('directory.add')}</Link>{/snippet}
                </Button>
        {/if}
    </div>

    <div class="flex flex-wrap items-end gap-4">
        <SegmentedControl label={t('directory.views')} options={views} bind:value={() => view, (value) => visit({ view: value })} />
        <form class="flex flex-wrap items-end gap-2" onsubmit={narrowTo} data-test="narrow">
            <div class="grid gap-1">
                <Label for="narrow-name">{t('directory.narrow.name')}</Label>
                <Input id="narrow-name" class="h-9 w-48" bind:value={name} autocomplete="off" />
            </div>
            <div class="grid gap-1">
                <Label for="narrow-function">{t('directory.narrow.function')}</Label>
                <Input id="narrow-function" class="h-9 w-40" bind:value={role} autocomplete="off" />
            </div>
            {#if view !== 'grouped'}
                <div class="grid gap-1">
                    <Label for="narrow-group">{t('directory.narrow.group')}</Label>
                    <select id="narrow-group" class={field} value={group === null ? '' : String(group)} onchange={(event) => visit({ group: event.currentTarget.value === '' ? null : Number(event.currentTarget.value) })}>
                        <option value="">{t('directory.narrow.any_group')}</option>
                        {#each groups as entry (entry.id)}
                            <option value={String(entry.id)}>{parishName(entry.parish)} › {entry.name}</option>
                        {/each}
                    </select>
                </div>
            {/if}
            <Button type="submit" variant="secondary">{t('directory.narrow.apply')}</Button>
            {#if narrowing !== null || group !== null}
                <Button type="button" variant="ghost" onclick={clear} data-test="clear-narrowing">{t('directory.narrow.clear')}</Button>
            {/if}
        </form>
    </div>

    {#snippet head()}
        <thead>
            <tr class="border-b text-left text-muted-foreground">
                {#each columns as column (column)}
                    <th scope="col" class="py-2 pr-4 font-medium" aria-sort={sortable[column] !== undefined && sort === sortable[column] ? (descending ? 'descending' : 'ascending') : undefined}>
                        {#if sortable[column] !== undefined}
                            <button type="button" class="inline-flex min-h-6 min-w-6 items-center underline-offset-4 hover:underline" onclick={() => sortBy(sortable[column])}>
                                {t(`directory.column.${column}`)}
                                {#if sort === sortable[column]}<span aria-hidden="true">{descending ? '↓' : '↑'}</span>{/if}
                            </button>
                        {:else}
                            {t(`directory.column.${column}`)}
                        {/if}
                    </th>
                {/each}
            </tr>
        </thead>
    {/snippet}

    {#if people !== null}
        <p class="text-sm text-muted-foreground" data-test="directory-total">{t('directory.total', { count: String(people.total) })}</p>
        {#if people.rows.length === 0}
            <p class="text-sm" data-test="directory-empty">{t(view === 'archive' ? 'directory.empty_archive' : 'directory.empty')}</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="w-full text-sm" data-test="directory-table">
                    <caption class="sr-only">{t(`directory.view.${view}`)}</caption>
                    {@render head()}
                    <tbody>
                        {#each people.rows as row (row.id)}
                            <tr class="border-b align-top" data-test="directory-row">
                                <PersonCells {row} {columns} />
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
            <nav class="flex flex-wrap items-center gap-3 text-sm" aria-label={t('directory.pages')}>
                <Button variant="ghost" size="sm" disabled={people.page <= 1} onclick={() => visit({ page: people.page - 1 })}>{t('directory.previous')}</Button>
                <span>{t('directory.page_of', { page: String(people.page), pages: String(people.lastPage) })}</span>
                <Button variant="ghost" size="sm" disabled={people.page >= people.lastPage} onclick={() => visit({ page: people.page + 1 })}>{t('directory.next')}</Button>
                <label class="flex items-center gap-2">
                    {t('directory.page_size')}
                    <select class={field} value={String(size)} onchange={(event) => visit({ size: Number(event.currentTarget.value) })}>
                        {#each sizes as offered (offered)}
                            <option value={String(offered)}>{offered}</option>
                        {/each}
                    </select>
                </label>
            </nav>
        {/if}
    {:else}
        <ul class="space-y-2" data-test="directory-groups">
            {#each groups.filter((entry) => entry.active) as entry, position (entry.id)}
                {@const before = groups.filter((other) => other.active)[position - 1]}
                {#if before === undefined || before.parish !== entry.parish}
                    <li><h2 class="pt-4 text-base font-medium">{parishName(entry.parish)}</h2></li>
                {/if}
                <li class="rounded-md border" style:margin-inline-start={`${depth(entry) * 1.5}rem`} data-test="directory-group">
                    <div class="flex flex-wrap items-center justify-between gap-2 p-2">
                        <button type="button" class="inline-flex min-h-6 items-center font-medium underline-offset-4 hover:underline" aria-expanded={open.includes(entry.id)} onclick={() => toggle(entry.id)} data-test="toggle-group">
                            {entry.name}
                        </button>
                        <span class="text-sm text-muted-foreground" data-test="group-counts">
                            {t('directory.group_counts', { members: String(entry.members), children: String(entry.children) })}
                        </span>
                        {#if entry.addresses.length > 0}
                            <a href={groupMail(entry.addresses)} class="inline-flex min-h-6 items-center text-sm underline underline-offset-4" data-test="mail-group">{t('directory.mail_group')}</a>
                        {/if}
                    </div>
                    {#if entry.people !== null}
                        {#if entry.people.length === 0}
                            <p class="px-2 pb-2 text-sm text-muted-foreground">{t('directory.group_empty')}</p>
                        {:else}
                            <div class="overflow-x-auto px-2 pb-2">
                                <table class="w-full text-sm">
                                    <caption class="sr-only">{entry.name}</caption>
                                    {@render head()}
                                    <tbody>
                                        {#each entry.people as row (row.id)}
                                            <tr class="border-b align-top" data-test="directory-row">
                                                <PersonCells {row} {columns} />
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}

    {#if view === 'alphabetical'}
        <p class="text-sm"><Link href={directoryAddress({ ...current, view: 'archive', page: 1 })} class="inline-flex min-h-6 items-center underline underline-offset-4">{t('directory.to_archive')}</Link></p>
    {/if}
</div>
