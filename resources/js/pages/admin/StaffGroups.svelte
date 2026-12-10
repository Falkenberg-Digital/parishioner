<script module lang="ts">
    import { index } from '@/routes/admin/staff-groups';

    export const layout = {
        breadcrumbs: [{ title: 'staff_groups.title', href: index() }],
    };
</script>

<script lang="ts">
    // The staff groups with their members and keepers, and the absence types (FR-ABS-003 to
    // FR-ABS-007, FR-ADM-022, FR-ADM-023, ADR-0093 items 1 to 3 and 5). The keepers of a group read and
    // keep the absences of its members; a member reads and keeps only their own.
    import { Form, router } from '@inertiajs/svelte';
    import StaffGroupsController from '@/actions/App/Adapters/Http/Administration/StaffGroupsController';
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

    type Entry = { id: number; name: string; active: boolean; absences: number };
    type Group = Entry & { members: number[]; keepers: number[] };
    type Kind = 'staff-groups' | 'absence-types';

    let {
        groups,
        types,
        people,
        accounts,
        limits,
    }: {
        groups: Group[];
        types: Entry[];
        people: { id: number; name: string }[];
        accounts: { id: number; name: string; username: string }[];
        limits: { name: number };
    } = $props();

    let tab = $state<Kind>('staff-groups');
    const tabs = $derived([
        { value: 'staff-groups', label: t('staff_groups.groups') },
        { value: 'absence-types', label: t('staff_groups.types') },
    ]);
    const entries = $derived<Entry[]>(tab === 'staff-groups' ? groups : types);

    // One entry at a time: its name, or the members or keepers of a group.
    let editing = $state<{ what: 'name'; entry: Entry | null } | { what: 'members' | 'keepers'; entry: Group } | null>(null);
    let filter = $state('');
    let chosen = $state<number[]>([]);

    function open(what: 'members' | 'keepers', group: Group): void {
        filter = '';
        chosen = [...(what === 'members' ? group.members : group.keepers)];
        editing = { what, entry: group };
    }
    function toggle(id: number): void {
        chosen = chosen.includes(id) ? chosen.filter((other) => other !== id) : [...chosen, id];
    }
    function saveChoice(): void {
        if (editing === null || editing.what === 'name') return;
        const target = editing;
        const url = target.what === 'members' ? StaffGroupsController.members.url(target.entry.id) : StaffGroupsController.keepers.url(target.entry.id);
        router.put(url, target.what === 'members' ? { persons: chosen } : { accounts: chosen }, { preserveScroll: true, onSuccess: () => (editing = null) });
    }
    // The server moves an entry one place per request, so a drag over several places is several
    // requests. The list shows every entry in the server's order, so its steps are the server's steps.
    async function move(entry: Entry, steps: number): Promise<void> {
        const action = StaffGroupsController.move.url({ kind: tab, entry: entry.id });
        for (let done = 0; done < Math.abs(steps); done++) {
            await new Promise<void>((resolve) =>
                router.post(action, { step: Math.sign(steps) }, { preserveScroll: true, onFinish: () => resolve() }),
            );
        }
    }
    function setActive(entry: Entry): void {
        router.put(StaffGroupsController.activate.url({ kind: tab, entry: entry.id }), { active: entry.active ? '0' : '1' }, { preserveScroll: true });
    }
    function remove(entry: Entry): void {
        router.delete(StaffGroupsController.destroy.url({ kind: tab, entry: entry.id }), { preserveScroll: true, onSuccess: () => (editing = null) });
    }
    const choices = $derived(
        (editing?.what === 'keepers' ? accounts.map((account) => ({ id: account.id, name: `${account.name} (${account.username})` })) : people).filter((choice) =>
            choice.name.toLocaleLowerCase().includes(filter.trim().toLocaleLowerCase()),
        ),
    );
    const names = (ids: number[], from: { id: number; name: string }[]): string =>
        from.filter((choice) => ids.includes(choice.id)).map((choice) => choice.name).join(', ');
</script>

<AppHead title={t('staff_groups.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading level={1} title={t('staff_groups.title')} description={t('staff_groups.description')} />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <SegmentedControl label={t('staff_groups.title')} options={tabs} bind:value={() => tab, (value) => (tab = value as Kind)} />
        <Button type="button" onclick={() => (editing = { what: 'name', entry: null })} data-test="add-entry">
            {t(tab === 'staff-groups' ? 'staff_groups.add_group' : 'staff_groups.add_type')}
        </Button>
    </div>

    {#key tab}
        <ReorderList
            items={entries}
            label={(entry) => entry.name}
            onmove={move}
            test="setup-entry"
        >
            {#snippet row(entry)}
                {@const group = tab === 'staff-groups' ? groups.find((candidate) => candidate.id === entry.id) : undefined}
                <div class="min-w-0 flex-1 space-y-1">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="font-medium">{entry.name}</span>
                            <span class="text-sm text-muted-foreground">{t('staff_groups.absence_count', { count: String(entry.absences) })}</span>
                            {#if !entry.active}<StatusBadge label={t('staff_groups.deactivated')} tone="neutral" />{/if}
                        </div>
                        <div class="flex flex-wrap gap-1">
                            {#if group}
                                <Button type="button" variant="outline" size="sm" onclick={() => open('members', group)} data-test="edit-members">
                                    {t('staff_groups.members')}<span class="sr-only"> {entry.name}</span>
                                </Button>
                                <Button type="button" variant="outline" size="sm" onclick={() => open('keepers', group)} data-test="edit-keepers">
                                    {t('staff_groups.keepers')}<span class="sr-only"> {entry.name}</span>
                                </Button>
                            {/if}
                            <Button type="button" variant="outline" size="sm" onclick={() => setActive(entry)}>
                                {t(entry.active ? 'staff_groups.deactivate' : 'staff_groups.reactivate')}<span class="sr-only"> {entry.name}</span>
                            </Button>
                            <Button type="button" variant="outline" size="sm" onclick={() => (editing = { what: 'name', entry })}>
                                {t('common.edit')}<span class="sr-only"> {entry.name}</span>
                            </Button>
                        </div>
                    </div>
                    {#if group}
                        <p class="text-sm text-muted-foreground">{t('staff_groups.member_list', { count: String(group.members.length), names: names(group.members, people) || '–' })}</p>
                        <p class="text-sm text-muted-foreground">{t('staff_groups.keeper_list', { names: names(group.keepers, accounts) || '–' })}</p>
                    {/if}
                </div>
            {/snippet}
        </ReorderList>
    {/key}
</div>

<Dialog open={editing !== null} onOpenChange={(isOpen) => { if (!isOpen) editing = null; }}>
    <DialogContent>
        {#if editing?.what === 'name'}
            {@const current = editing}
            <DialogTitle>{current.entry === null ? t(tab === 'staff-groups' ? 'staff_groups.add_group' : 'staff_groups.add_type') : t('staff_groups.edit')}</DialogTitle>
            <Form
                {...(current.entry === null ? StaffGroupsController.store.form({ kind: tab }) : StaffGroupsController.update.form({ kind: tab, entry: current.entry.id }))}
                class="space-y-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="setup-name">{t('staff_groups.name')}</Label>
                        <Input id="setup-name" name="name" required maxlength={limits.name} value={current.entry?.name ?? ''} />
                        <InputError message={errors.name} />
                    </div>
                    <DialogFooter>
                        {#if current.entry !== null}
                            <Button type="button" variant="destructive" onclick={() => remove(current.entry!)} data-test="remove-entry">{t('staff_groups.remove')}</Button>
                        {/if}
                        <Button type="submit" disabled={processing}>{t('common.save')}</Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {:else if editing !== null}
            {@const current = editing}
            <DialogTitle>{t(current.what === 'members' ? 'staff_groups.members_of' : 'staff_groups.keepers_of', { name: current.entry.name })}</DialogTitle>
            {#if current.what === 'keepers'}
                <p class="text-sm text-muted-foreground">{t('staff_groups.keepers_description')}</p>
            {/if}
            <div class="grid gap-1">
                <Label for="choice-filter">{t('staff_groups.filter')}</Label>
                <Input id="choice-filter" bind:value={filter} autocomplete="off" />
            </div>
            <fieldset class="max-h-72 space-y-1 overflow-y-auto rounded-md border p-2" data-test="choices">
                <legend class="sr-only">{t(current.what === 'members' ? 'staff_groups.members' : 'staff_groups.keepers')}</legend>
                {#each choices as choice (choice.id)}
                    <label class="flex min-h-6 items-center gap-2 text-sm">
                        <input type="checkbox" checked={chosen.includes(choice.id)} onchange={() => toggle(choice.id)} />
                        {choice.name}
                    </label>
                {/each}
            </fieldset>
            <DialogFooter>
                <Button type="button" onclick={saveChoice} data-test="save-choice">{t('common.save')}</Button>
            </DialogFooter>
        {/if}
    </DialogContent>
</Dialog>
