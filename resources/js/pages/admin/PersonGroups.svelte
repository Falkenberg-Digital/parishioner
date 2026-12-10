<script module lang="ts">
    import { index } from '@/routes/admin/person-groups';

    export const layout = {
        breadcrumbs: [{ title: 'person_groups.title', href: index() }],
    };
</script>

<script lang="ts">
    // The person groups of the directory and the template new parishes start from (FR-DIR-009 to
    // FR-DIR-012, FR-ADM-024, ADR-0092 item 3). A group lies under the whole tenant or one parish, and
    // may lie under another group of the same place.
    import { Form, router } from '@inertiajs/svelte';
    import PersonGroupsController from '@/actions/App/Adapters/Http/Administration/PersonGroupsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import ReorderList from '@/components/resources/ReorderList.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { SegmentedControl } from '@/components/ui/segmented-control';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { t } from '@/lib/i18n';

    type Group = { id: number; name: string; parent: number | null; parish: number | null; active: boolean; members: number; children: number };
    type Entry = { id: number; name: string };

    let {
        groups,
        template,
        parishes,
        limits,
    }: {
        groups: Group[];
        template: Entry[];
        parishes: { id: number; name: string; active: boolean }[];
        limits: { name: number };
    } = $props();

    type Tab = 'groups' | 'template';
    let tab = $state<Tab>('groups');
    const tabs = $derived([
        { value: 'groups', label: t('person_groups.groups') },
        { value: 'template', label: t('person_groups.template') },
    ]);

    // One group or template entry at a time; `entry` null adds a new one under `parish`.
    let editing = $state<{ kind: 'group'; entry: Group | null; parish: number | null } | { kind: 'template'; entry: Entry | null } | null>(null);

    const places = $derived([{ id: null as number | null, name: t('directory.whole_tenant') }, ...parishes.map((parish) => ({ id: parish.id as number | null, name: parish.name }))]);
    const inPlace = (parish: number | null): Group[] => groups.filter((group) => group.parish === parish);
    // A group may lie under any group of its place that is not itself or below it (FR-DIR-010).
    const isBelow = (group: Group | null, candidate: Group): boolean => {
        for (let current: Group | undefined = candidate; current !== undefined; current = groups.find((other) => other.id === current?.parent)) {
            if (group !== null && current.id === group.id) return true;
        }
        return false;
    };
    const parents = (group: Group | null, parish: number | null): Group[] => inPlace(parish).filter((candidate) => !isBelow(group, candidate));

    // The groups at the top of a place and the groups under a group; the server moves a group
    // among its siblings, which are the groups under the same parent in the same place.
    const rootsOf = (place: number | null): Group[] =>
        inPlace(place).filter((group) => group.parent === null);
    const childrenOf = (group: Group): Group[] =>
        groups.filter((candidate) => candidate.parent === group.id && candidate.parish === group.parish);

    // The server moves an entry one place per request, so a drag over several places is several
    // requests. The server moves a group among its siblings, so the steps of a list of siblings
    // are the server's steps.
    async function move(action: string, steps: number): Promise<void> {
        for (let done = 0; done < Math.abs(steps); done++) {
            await new Promise<void>((resolve) =>
                router.post(action, { step: Math.sign(steps) }, { preserveScroll: true, onFinish: () => resolve() }),
            );
        }
    }

    function setActive(group: Group): void {
        router.put(PersonGroupsController.activate.url(group.id), { active: group.active ? '0' : '1' }, { preserveScroll: true });
    }
    function remove(action: string): void {
        router.delete(action, { preserveScroll: true, onSuccess: () => (editing = null) });
    }
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead title={t('person_groups.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading level={1} title={t('person_groups.title')} description={t('person_groups.description')} />

    <SegmentedControl label={t('person_groups.title')} options={tabs} bind:value={() => tab, (value) => (tab = value as Tab)} />

    {#if tab === 'groups'}
        {#each places as place (place.id ?? 0)}
            <section class="space-y-2" data-test="group-place">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-medium">{place.name}</h2>
                    <Button type="button" variant="outline" size="sm" onclick={() => (editing = { kind: 'group', entry: null, parish: place.id })} data-test="add-group">
                        {t('person_groups.add')}<span class="sr-only"> {place.name}</span>
                    </Button>
                </div>
                {#if inPlace(place.id).length === 0}
                    <p class="text-sm text-muted-foreground">{t('person_groups.none')}</p>
                {:else}
                    {@render branch(rootsOf(place.id), true)}
                {/if}
            </section>
        {/each}
    {:else}
        <section class="space-y-3" data-test="group-template">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted-foreground">{t('person_groups.template_description')}</p>
                <Button type="button" onclick={() => (editing = { kind: 'template', entry: null })} data-test="add-template-entry">{t('person_groups.add_template')}</Button>
            </div>
            <ReorderList
                items={template}
                label={(entry) => entry.name}
                onmove={(entry, steps) => move(PersonGroupsController.moveTemplate.url(entry.id), steps)}
                test="template-entry"
            >
                {#snippet row(entry)}
                    <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-2">
                        <span>{entry.name}</span>
                        <div class="flex flex-wrap gap-1">
                            <Button type="button" variant="outline" size="sm" onclick={() => (editing = { kind: 'template', entry })}>
                                {t('common.edit')}<span class="sr-only"> {entry.name}</span>
                            </Button>
                        </div>
                    </div>
                {/snippet}
            </ReorderList>
        </section>
    {/if}
</div>

{#snippet branch(items: Group[], root: boolean)}
    <ReorderList
        {items}
        label={(group) => group.name}
        onmove={(group, steps) => move(PersonGroupsController.move.url(group.id), steps)}
        test={root ? 'person-group' : 'person-group-below'}
        class={root
            ? 'rounded-lg border border-border'
            : 'mt-2 ml-4 border-l-2 border-border pl-3'}
    >
        {#snippet row(group)}
            <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="font-medium">{group.name}</span>
                    <span class="text-sm text-muted-foreground">{t('directory.group_counts', { members: String(group.members), children: String(group.children) })}</span>
                    {#if !group.active}<StatusBadge label={t('person_groups.deactivated')} tone="neutral" />{/if}
                </div>
                <div class="flex flex-wrap gap-1">
                    <Button type="button" variant="outline" size="sm" onclick={() => setActive(group)}>
                        {t(group.active ? 'person_groups.deactivate' : 'person_groups.reactivate')}<span class="sr-only"> {group.name}</span>
                    </Button>
                    <Button type="button" variant="outline" size="sm" onclick={() => (editing = { kind: 'group', entry: group, parish: group.parish })}>
                        {t('common.edit')}<span class="sr-only"> {group.name}</span>
                    </Button>
                </div>
            </div>
        {/snippet}
        {#snippet below(group)}
            {#if childrenOf(group).length > 0}
                <div class="basis-full">
                    {@render branch(childrenOf(group), false)}
                </div>
            {/if}
        {/snippet}
    </ReorderList>
{/snippet}

<Dialog open={editing !== null} onOpenChange={(open) => { if (!open) editing = null; }}>
    <DialogContent>
        {#if editing?.kind === 'group'}
            {@const current = editing}
            <DialogTitle>{current.entry === null ? t('person_groups.add') : t('person_groups.edit')}</DialogTitle>
            <Form
                {...(current.entry === null ? PersonGroupsController.store.form() : PersonGroupsController.update.form(current.entry.id))}
                class="space-y-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="group-name">{t('person_groups.name')}</Label>
                        <Input id="group-name" name="name" required maxlength={limits.name} value={current.entry?.name ?? ''} />
                        <InputError message={errors.name} />
                    </div>
                    {#if current.entry === null}
                        <input type="hidden" name="parish" value={current.parish === null ? '' : String(current.parish)} />
                    {/if}
                    <div class="grid gap-1">
                        <Label for="group-parent">{t('person_groups.parent')}</Label>
                        <select id="group-parent" name="parent" class={field} value={current.entry?.parent === null || current.entry === null ? '' : String(current.entry.parent)}>
                            <option value="">{t('person_groups.no_parent')}</option>
                            {#each parents(current.entry, current.parish) as candidate (candidate.id)}
                                <option value={String(candidate.id)}>{candidate.name}</option>
                            {/each}
                        </select>
                        <InputError message={errors.parent} />
                        <InputError message={errors.parish} />
                    </div>
                    <DialogFooter>
                        {#if current.entry !== null}
                            <Button type="button" variant="destructive" onclick={() => remove(PersonGroupsController.destroy.url(current.entry!.id))} data-test="remove-group">{t('person_groups.remove')}</Button>
                        {/if}
                        <Button type="submit" disabled={processing}>{t('common.save')}</Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {:else if editing?.kind === 'template'}
            {@const current = editing}
            <DialogTitle>{current.entry === null ? t('person_groups.add_template') : t('person_groups.edit')}</DialogTitle>
            <Form
                {...(current.entry === null ? PersonGroupsController.storeTemplate.form() : PersonGroupsController.updateTemplate.form(current.entry.id))}
                class="space-y-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="template-name">{t('person_groups.name')}</Label>
                        <Input id="template-name" name="template_name" required maxlength={limits.name} value={current.entry?.name ?? ''} />
                        <InputError message={errors.template_name} />
                    </div>
                    <DialogFooter>
                        {#if current.entry !== null}
                            <Button type="button" variant="destructive" onclick={() => remove(PersonGroupsController.destroyTemplate.url(current.entry!.id))}>{t('person_groups.remove')}</Button>
                        {/if}
                        <Button type="submit" disabled={processing}>{t('common.save')}</Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {/if}
    </DialogContent>
</Dialog>
