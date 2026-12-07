<script module lang="ts">
    import { index } from '@/routes/resources';

    export const layout = {
        breadcrumbs: [{ title: 'resources.title', href: index() }],
    };
</script>

<script lang="ts">
    // The resource catalog (FR-BKG-001 to FR-BKG-010, ADR-0047) as a list page (ADR-0066, ADR-0068):
    // one kind of resource at a time, read-only rows, one dialog to add or edit a resource with its
    // names per language, and the deactivated ones behind a switch. Every resource shows its name or
    // code next to its colour, so colour is never the only difference (FR-BKG-005 criterion 3).
    import { Form, page, router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import ResourcesController from '@/actions/App/Adapters/Http/Resources/ResourcesController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import ReorderList from '@/components/resources/ReorderList.svelte';
    import TranslationFields from '@/components/translations/TranslationFields.svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { ColourPalette } from '@/components/ui/colour-palette';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { SegmentedControl } from '@/components/ui/segmented-control';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { t } from '@/lib/i18n';
    import { visible as shown, wholeListSteps } from '@/lib/ordering';
    import type { Translations } from '@/lib/translations';

    type Named = { original: string; translations: Translations };
    type Parish = { id: number; name: string; shortCode: string; active: boolean };
    type Building = Named & {
        id: number;
        parish: number;
        name: string;
        site: string;
        colour: string | null;
        active: boolean;
    };
    type Group = Named & {
        id: number;
        name: string | null;
        kind: 'standard' | 'equipment';
        active: boolean;
    };
    type Room = Named & {
        id: number;
        building: number;
        group: number;
        shortCode: string;
        name: string;
        bufferBefore: number;
        bufferAfter: number;
        colour: string | null;
        approvalRequired: boolean;
        active: boolean;
    };
    type Equipment = Named & {
        id: number;
        room: number | null;
        name: string;
        colour: string | null;
        approvalRequired: boolean;
        active: boolean;
    };
    type Coupling = {
        id: number;
        blocking: number;
        blocked: number;
        reason: string | null;
    };

    let {
        parishes,
        buildings,
        groups,
        rooms,
        equipment,
        couplings,
        limits,
        locales,
    }: {
        parishes: Parish[];
        buildings: Building[];
        groups: Group[];
        rooms: Room[];
        equipment: Equipment[];
        couplings: Coupling[];
        limits: { name: number; shortCode: number; buffer: number; reason: number };
        locales: string[];
    } = $props();

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    type Kind = 'buildings' | 'groups' | 'rooms' | 'equipment' | 'couplings';
    const headings: Record<Kind, string> = {
        buildings: 'resources.buildings',
        groups: 'resources.groups',
        rooms: 'resources.rooms',
        equipment: 'resources.equipment',
        couplings: 'resources.couplings',
    };
    const descriptions: Partial<Record<Kind, string>> = {
        groups: 'resources.groups_description',
        rooms: 'resources.rooms_description',
        equipment: 'resources.equipment_description',
        couplings: 'resources.couplings_description',
    };
    const adds: Record<Kind, string> = {
        buildings: 'resources.add_building',
        groups: 'resources.add_group',
        rooms: 'resources.add_room',
        equipment: 'resources.add_equipment',
        couplings: 'resources.add_coupling',
    };

    // One kind of resource at a time (ADR-0066). A link to a room or a piece of equipment opens its kind.
    let tab = $state<Kind>('buildings');

    // The room dialog: the building decides the first part of the short code (ADR-0047 item 3), so
    // the code shows the parish code of the chosen building and asks only for the rest.
    let pickedBuilding = $state('');
    let codeRest = $state('');
    const picked = $derived(buildings.find((building) => String(building.id) === pickedBuilding));
    const pickedName = $derived(picked?.name ?? '');
    const codePrefix = $derived(`${parishOf(picked)?.shortCode ?? ''}-`);
    $effect(() => {
        if (editing?.kind !== 'rooms') {
            return;
        }
        const room = editing.entry;
        pickedBuilding = String(room?.building ?? buildingsFor(null)[0]?.id ?? '');
        const prefix = `${parishOf(buildings.find((building) => building.id === room?.building))?.shortCode ?? ''}-`;
        codeRest = room === null ? '' : room.shortCode.startsWith(prefix) ? room.shortCode.slice(prefix.length) : room.shortCode;
    });
    const tabs = $derived(
        (Object.keys(headings) as Kind[]).map((kind) => ({
            value: kind,
            label: t(headings[kind]),
        })),
    );
    onMount(() => {
        const target = /^#(room|equipment)-\d+$/.exec(window.location.hash)?.[1];
        if (target !== undefined) {
            tab = target === 'room' ? 'rooms' : 'equipment';
        }
    });

    // One thing at a time: the dialog edits the entry it holds, or adds one of its kind when it holds none.
    type Editing =
        | { kind: 'buildings'; entry: Building | null }
        | { kind: 'groups'; entry: Group | null }
        | { kind: 'rooms'; entry: Room | null }
        | { kind: 'equipment'; entry: Equipment | null }
        | { kind: 'couplings'; entry: Coupling | null };
    let editing = $state<Editing | null>(null);

    // Deactivated resources are hidden unless asked for, and always come last (ADR-0068).
    let showOff = $state(false);
    const ordered = $derived({ buildings, groups, rooms, equipment });
    const deactivated = $derived(
        tab === 'couplings'
            ? 0
            : ordered[tab].filter((entry) => !entry.active).length,
    );

    const actions = {
        buildings: {
            move: ResourcesController.moveBuilding,
            activate: ResourcesController.activateBuilding,
        },
        groups: {
            move: ResourcesController.moveGroup,
            activate: ResourcesController.activateGroup,
        },
        rooms: {
            move: ResourcesController.moveRoom,
            activate: ResourcesController.activateRoom,
        },
        equipment: {
            move: ResourcesController.moveEquipment,
            activate: ResourcesController.activateEquipment,
        },
    };

    type Ordered = Exclude<Kind, 'couplings'>;
    type Entry = { id: number; active: boolean };

    // The server moves a resource one place per request; `steps` counts places in the list as shown.
    async function move(kind: Ordered, entries: Entry[], entry: Entry, steps: number): Promise<void> {
        const whole = wholeListSteps(entries, entry, steps, showOff);
        const action = actions[kind].move.form(entry.id).action;
        for (let done = 0; done < Math.abs(whole); done++) {
            await new Promise<void>((resolve) =>
                router.post(
                    action,
                    { step: Math.sign(whole) },
                    { preserveScroll: true, onFinish: () => resolve() },
                ),
            );
        }
    }

    function setActive(kind: Ordered, entry: Entry): void {
        router.put(
            actions[kind].activate.form(entry.id).action,
            { active: entry.active ? '0' : '1' },
            { preserveScroll: true, onSuccess: () => (editing = null) },
        );
    }

    function removeCoupling(coupling: Coupling): void {
        router.delete(ResourcesController.destroyCoupling.form(coupling.id).action, {
            preserveScroll: true,
            onSuccess: () => (editing = null),
        });
    }

    function groupName(group: Group): string {
        return group.name ?? t('resources.equipment_group');
    }

    function parishOf(building: Building | undefined): Parish | undefined {
        return parishes.find((parish) => parish.id === building?.parish);
    }

    function roomLabel(id: number | null): string {
        const room = rooms.find((candidate) => candidate.id === id);

        return room === undefined ? '' : `${room.shortCode} · ${room.name}`;
    }

    // A deactivated entry is offered for nothing new, but stays selected where it is (ADR-0047 item 9).
    const activeParishes = $derived(parishes.filter((parish) => parish.active));
    function buildingsFor(room: Room | null): Building[] {
        return buildings.filter(
            (building) =>
                (building.active || building.id === room?.building) &&
                (room === null ||
                    building.parish ===
                        buildings.find((own) => own.id === room.building)?.parish),
        );
    }
    function groupsFor(current: number | null): Group[] {
        return groups.filter(
            (group) =>
                group.kind === 'standard' && (group.active || group.id === current),
        );
    }
    function roomsFor(current: number | null): Room[] {
        return rooms.filter((room) => room.active || room.id === current);
    }
    const roomPossible = $derived(
        buildings.some((building) => building.active) && groupsFor(null).length > 0,
    );
    const addPossible = $derived(
        (tab !== 'rooms' || roomPossible) &&
            (tab !== 'couplings' || roomsFor(null).length > 1),
    );

    function add(): void {
        editing = { kind: tab, entry: null };
    }

    function title(current: Editing): string {
        if (current.entry === null) {
            return t(adds[current.kind]);
        }
        switch (current.kind) {
            case 'groups':
                return groupName(current.entry as Group);
            case 'rooms':
                return (current.entry as Room).shortCode;
            case 'couplings':
                return t('resources.couplings');
            default:
                return (current.entry as Building | Equipment).name;
        }
    }
</script>

{#snippet swatch(colour: string | null)}
    {#if colour !== null}
        <span
            class="inline-block size-4 rounded-sm border border-border"
            style:background-color={colour}
            aria-hidden="true"
        ></span>
    {/if}
{/snippet}

{#snippet inactive(active: boolean)}
    {#if !active}
        <StatusBadge label={t('resources.deactivated')} tone="neutral" />
    {/if}
{/snippet}

{#snippet editButton(name: string, open: () => void)}
    <Button type="button" variant="outline" size="sm" onclick={open} data-test="edit-entry">
        {t('common.edit')}<span class="sr-only"> {name}</span>
    </Button>
{/snippet}

{#snippet nameField(value: string, error: string | undefined)}
    <div class="grid gap-1">
        <Label for="entry-name">{t('resources.name')}</Label>
        <Input
            id="entry-name"
            name="name"
            defaultValue={value}
            required
            maxlength={limits.name}
            autocomplete="off"
        />
        <InputError message={error} />
    </div>
{/snippet}

{#snippet names(entry: Named | null, errors: Record<string, string | undefined>)}
    <TranslationFields
        id="entry-translations"
        {locales}
        translations={entry?.translations ?? {}}
        original={entry?.original ?? ''}
        maxlength={limits.name}
        {errors}
    />
{/snippet}

{#snippet colourField(value: string | null, error: string | undefined)}
    <div class="grid gap-1">
        <Label for="entry-colour">{t('resources.colour')}</Label>
        <ColourPalette id="entry-colour" name="colour" label={t('resources.colour')} value={value ?? ''} />
        <InputError message={error} />
    </div>
{/snippet}

{#snippet approvalField(checked: boolean)}
    <label for="entry-approval" class="flex min-h-9 items-center gap-2 text-sm">
        <input
            id="entry-approval"
            type="checkbox"
            name="approval_required"
            value="1"
            {checked}
            class="size-4"
        />
        {t('resources.approval_required')}
    </label>
{/snippet}

<AppHead title={t('resources.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('resources.title')}
        description={t('resources.description')}
    />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <SegmentedControl
            label={t('resources.title')}
            options={tabs}
            bind:value={() => tab, (value) => (tab = value as Kind)}
        />
        {#if deactivated > 0 || (showOff && tab !== 'couplings')}
            <label class="flex items-center gap-2 text-sm">
                {t('resources.show_deactivated', { count: String(deactivated) })}
                <Switch bind:checked={showOff} data-test="show-deactivated" />
            </label>
        {/if}
    </div>

    <section class="space-y-3" aria-labelledby="resources-heading">
        <h2 id="resources-heading" class="sr-only">{t(headings[tab])}</h2>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-muted-foreground">
                {#if tab === 'rooms' && !roomPossible}
                    {t('resources.room_needs')}
                {:else}
                    {@const description = descriptions[tab]}
                    {#if description !== undefined}{t(description)}{/if}
                {/if}
            </p>
            {#if addPossible}
                <Button type="button" onclick={add} data-test={`add-${tab}`}>
                    {t(adds[tab])}
                </Button>
            {/if}
        </div>

        {#if tab === 'buildings'}
            <ReorderList
                items={shown(buildings, showOff)}
                label={(building) => building.name}
                onmove={(building, steps) => move('buildings', buildings, building, steps)}
                test="building"
            >
                {#snippet row(building)}
                    <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3">
                        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            {@render swatch(building.colour)}
                            <span class="font-medium">{building.name}</span>
                            <span class="text-sm text-muted-foreground">
                                {parishOf(building)?.name} · {building.site}
                            </span>
                            {@render inactive(building.active)}
                        </div>
                        {@render editButton(building.name, () => (editing = { kind: 'buildings', entry: building }))}
                    </div>
                {/snippet}
            </ReorderList>
        {:else if tab === 'groups'}
            <ReorderList
                items={shown(groups, showOff)}
                label={groupName}
                onmove={(group, steps) => move('groups', groups, group, steps)}
                test="group"
            >
                {#snippet row(group)}
                    <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3">
                        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="font-medium">{groupName(group)}</span>
                            {@render inactive(group.active)}
                        </div>
                        {#if group.kind === 'standard'}
                            {@render editButton(groupName(group), () => (editing = { kind: 'groups', entry: group }))}
                        {/if}
                    </div>
                {/snippet}
            </ReorderList>
        {:else if tab === 'rooms'}
            <ReorderList
                items={shown(rooms, showOff)}
                label={(room) => room.shortCode}
                onmove={(room, steps) => move('rooms', rooms, room, steps)}
                test="room"
            >
                {#snippet row(room)}
                    <div
                        id={`room-${room.id}`}
                        class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3"
                    >
                        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            {@render swatch(room.colour)}
                            <span class="font-mono">{room.shortCode}</span>
                            <span class="font-medium">{room.name}</span>
                            <span class="text-sm text-muted-foreground">
                                {buildings.find((building) => building.id === room.building)?.name}
                            </span>
                            {@render inactive(room.active)}
                        </div>
                        {@render editButton(room.shortCode, () => (editing = { kind: 'rooms', entry: room }))}
                    </div>
                {/snippet}
            </ReorderList>
        {:else if tab === 'equipment'}
            <ReorderList
                items={shown(equipment, showOff)}
                label={(piece) => piece.name}
                onmove={(piece, steps) => move('equipment', equipment, piece, steps)}
                test="equipment"
            >
                {#snippet row(piece)}
                    <div
                        id={`equipment-${piece.id}`}
                        class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3"
                    >
                        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            {@render swatch(piece.colour)}
                            <span class="font-medium">{piece.name}</span>
                            {#if piece.room !== null}
                                <span class="text-sm text-muted-foreground">{roomLabel(piece.room)}</span>
                            {/if}
                            {@render inactive(piece.active)}
                        </div>
                        {@render editButton(piece.name, () => (editing = { kind: 'equipment', entry: piece }))}
                    </div>
                {/snippet}
            </ReorderList>
        {:else if couplings.length > 0}
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each couplings as coupling (coupling.id)}
                    <li class="flex flex-wrap items-center justify-between gap-3 p-3" data-test="coupling">
                        <div class="text-sm">
                            <p>
                                {t('resources.coupling_rule', {
                                    blocking: roomLabel(coupling.blocking),
                                    blocked: roomLabel(coupling.blocked),
                                })}
                            </p>
                            {#if coupling.reason !== null}
                                <p class="text-muted-foreground">
                                    {t('resources.reason')}: {coupling.reason}
                                </p>
                            {/if}
                        </div>
                        {@render editButton(roomLabel(coupling.blocking), () => (editing = { kind: 'couplings', entry: coupling }))}
                    </li>
                {/each}
            </ul>
        {/if}
    </section>
    <InputError message={(page.props.errors as Record<string, string> | undefined)?.active} />
</div>

<Dialog open={editing !== null} onOpenChange={(value: boolean) => !value && (editing = null)}>
    <DialogContent class="max-w-xl">
        {#if editing}
            {@const current = editing}
            <DialogTitle>{title(current)}</DialogTitle>
            {#snippet footer(processing: boolean, entry: Entry | null, kind: Ordered)}
                <DialogFooter>
                    {#if entry}
                        <Button
                            type="button"
                            variant="ghost"
                            class="text-destructive-foreground sm:mr-auto"
                            onclick={() => setActive(kind, entry)}
                            data-test="toggle-entry"
                        >
                            {entry.active ? t('resources.deactivate') : t('resources.reactivate')}
                        </Button>
                    {/if}
                    <Button type="button" variant="outline" onclick={() => (editing = null)}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" disabled={processing} data-test="save-entry">
                        {t('common.save')}
                    </Button>
                </DialogFooter>
            {/snippet}

            {#if current.kind === 'buildings'}
                {@const building = current.entry}
                <Form
                    {...building
                        ? ResourcesController.updateBuilding.form(building.id)
                        : ResourcesController.storeBuilding.form()}
                    class="grid gap-4"
                    options={{ preserveScroll: true }}
                    onSuccess={() => (editing = null)}
                >
                    {#snippet children({ errors, processing })}
                        {#if building === null}
                            <div class="grid gap-1">
                                <Label for="entry-parish">{t('resources.parish')}</Label>
                                <select id="entry-parish" name="parish" required class={select}>
                                    {#each activeParishes as parish (parish.id)}
                                        <option value={String(parish.id)}>{parish.name}</option>
                                    {/each}
                                </select>
                                <InputError message={errors.parish} />
                            </div>
                        {/if}
                        {@render nameField(building?.name ?? '', errors.name)}
                        {@render names(building, errors)}
                        <div class="grid gap-1">
                            <Label for="entry-site">{t('resources.site')}</Label>
                            <Input
                                id="entry-site"
                                name="site"
                                defaultValue={building?.site ?? ''}
                                required
                                maxlength={limits.name}
                                autocomplete="off"
                            />
                            <InputError message={errors.site} />
                        </div>
                        {@render colourField(building?.colour ?? null, errors.colour)}
                        {@render footer(processing, building, 'buildings')}
                    {/snippet}
                </Form>
            {:else if current.kind === 'groups'}
                {@const group = current.entry}
                <Form
                    {...group
                        ? ResourcesController.updateGroup.form(group.id)
                        : ResourcesController.storeGroup.form()}
                    class="grid gap-4"
                    options={{ preserveScroll: true }}
                    onSuccess={() => (editing = null)}
                >
                    {#snippet children({ errors, processing })}
                        {@render nameField(group?.name ?? '', errors.name)}
                        {@render names(group, errors)}
                        {@render footer(processing, group, 'groups')}
                    {/snippet}
                </Form>
            {:else if current.kind === 'rooms'}
                {@const room = current.entry}
                <Form
                    {...room
                        ? ResourcesController.updateRoom.form(room.id)
                        : ResourcesController.storeRoom.form()}
                    class="grid gap-4"
                    options={{ preserveScroll: true }}
                    onSuccess={() => (editing = null)}
                >
                    {#snippet children({ errors, processing })}
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-1">
                                <Label for="entry-building">{t('resources.building')}</Label>
                                <select id="entry-building" name="building" required bind:value={pickedBuilding} class={select}>
                                    {#each buildingsFor(room) as building (building.id)}
                                        <option value={String(building.id)}>{building.name}</option>
                                    {/each}
                                </select>
                                <InputError message={errors.building} />
                            </div>
                            <div class="grid gap-1">
                                <Label for="entry-group">{t('resources.group')}</Label>
                                <select
                                    id="entry-group"
                                    name="group"
                                    required
                                    value={room === null ? undefined : String(room.group)}
                                    class={select}
                                >
                                    {#each groupsFor(room?.group ?? null) as group (group.id)}
                                        <option value={String(group.id)}>{groupName(group)}</option>
                                    {/each}
                                </select>
                                <InputError message={errors.group} />
                            </div>
                        </div>
                        {@render nameField(room?.name ?? '', errors.name)}
                        {@render names(room, errors)}
                        <div class="grid gap-1">
                            <Label for="entry-code">{t('resources.short_code')}</Label>
                            <div class="flex w-64 max-w-full">
                                <span class="flex items-center rounded-l-md border border-r-0 border-input bg-muted px-3 font-mono text-sm" data-test="code-prefix">{codePrefix}</span>
                                <Input
                                    id="entry-code"
                                    bind:value={codeRest}
                                    required
                                    maxlength={limits.shortCode - codePrefix.length}
                                    autocomplete="off"
                                    class="rounded-l-none font-mono uppercase"
                                    aria-describedby="entry-code-hint"
                                />
                            </div>
                            <input type="hidden" name="short_code" value={codePrefix + codeRest.trim()} />
                            <span id="entry-code-hint" class="text-xs text-muted-foreground">
                                {t('resources.short_code_hint', { building: pickedName })}
                            </span>
                            <InputError message={errors.short_code} />
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-1">
                                <Label for="entry-before">{t('resources.buffer_before')}</Label>
                                <Input
                                    id="entry-before"
                                    name="buffer_before"
                                    type="number"
                                    min={0}
                                    max={limits.buffer}
                                    defaultValue={String(room?.bufferBefore ?? 0)}
                                    required
                                    class="w-24"
                                />
                                <InputError message={errors.buffer_before} />
                            </div>
                            <div class="grid gap-1">
                                <Label for="entry-after">{t('resources.buffer_after')}</Label>
                                <Input
                                    id="entry-after"
                                    name="buffer_after"
                                    type="number"
                                    min={0}
                                    max={limits.buffer}
                                    defaultValue={String(room?.bufferAfter ?? 0)}
                                    required
                                    class="w-24"
                                />
                                <InputError message={errors.buffer_after} />
                            </div>
                        </div>
                        {@render colourField(room?.colour ?? null, errors.colour)}
                        {@render approvalField(room?.approvalRequired ?? false)}
                        {@render footer(processing, room, 'rooms')}
                    {/snippet}
                </Form>
            {:else if current.kind === 'equipment'}
                {@const piece = current.entry}
                <Form
                    {...piece
                        ? ResourcesController.updateEquipment.form(piece.id)
                        : ResourcesController.storeEquipment.form()}
                    class="grid gap-4"
                    options={{ preserveScroll: true }}
                    onSuccess={() => (editing = null)}
                >
                    {#snippet children({ errors, processing })}
                        {@render nameField(piece?.name ?? '', errors.name)}
                        {@render names(piece, errors)}
                        <div class="grid gap-1">
                            <Label for="entry-room">{t('resources.attached_to')}</Label>
                            <select
                                id="entry-room"
                                name="room"
                                value={piece?.room === null || piece === null ? '' : String(piece.room)}
                                class={select}
                            >
                                <option value="">{t('resources.free_standing')}</option>
                                {#each roomsFor(piece?.room ?? null) as room (room.id)}
                                    <option value={String(room.id)}>{roomLabel(room.id)}</option>
                                {/each}
                            </select>
                            <InputError message={errors.room} />
                        </div>
                        {@render colourField(piece?.colour ?? null, errors.colour)}
                        {@render approvalField(piece?.approvalRequired ?? false)}
                        {@render footer(processing, piece, 'equipment')}
                    {/snippet}
                </Form>
            {:else}
                {@const coupling = current.entry}
                <Form
                    {...coupling
                        ? ResourcesController.updateCoupling.form(coupling.id)
                        : ResourcesController.storeCoupling.form()}
                    class="grid gap-4"
                    options={{ preserveScroll: true }}
                    onSuccess={() => (editing = null)}
                >
                    {#snippet children({ errors, processing })}
                        {#if coupling === null}
                            <div class="grid gap-1">
                                <Label for="entry-blocking">{t('resources.blocking_room')}</Label>
                                <select id="entry-blocking" name="blocking" required class={select}>
                                    {#each roomsFor(null) as room (room.id)}
                                        <option value={String(room.id)}>{roomLabel(room.id)}</option>
                                    {/each}
                                </select>
                                <InputError message={errors.blocking ?? errors.room} />
                            </div>
                            <div class="grid gap-1">
                                <Label for="entry-blocked">{t('resources.blocked_room')}</Label>
                                <select id="entry-blocked" name="blocked" required class={select}>
                                    {#each roomsFor(null) as room (room.id)}
                                        <option value={String(room.id)}>{roomLabel(room.id)}</option>
                                    {/each}
                                </select>
                                <InputError message={errors.blocked} />
                            </div>
                        {:else}
                            <p class="text-sm">
                                {t('resources.coupling_rule', {
                                    blocking: roomLabel(coupling.blocking),
                                    blocked: roomLabel(coupling.blocked),
                                })}
                            </p>
                        {/if}
                        <div class="grid gap-1">
                            <Label for="entry-reason">{t('resources.reason')}</Label>
                            <Input
                                id="entry-reason"
                                name="reason"
                                defaultValue={coupling?.reason ?? ''}
                                maxlength={limits.reason}
                                autocomplete="off"
                            />
                            <InputError message={errors.reason} />
                        </div>
                        <DialogFooter>
                            {#if coupling}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    class="text-destructive-foreground sm:mr-auto"
                                    onclick={() => removeCoupling(coupling)}
                                    data-test="remove-coupling"
                                >
                                    {t('resources.remove_coupling')}
                                </Button>
                            {/if}
                            <Button type="button" variant="outline" onclick={() => (editing = null)}>
                                {t('common.cancel')}
                            </Button>
                            <Button type="submit" disabled={processing} data-test="save-entry">
                                {t('common.save')}
                            </Button>
                        </DialogFooter>
                    {/snippet}
                </Form>
            {/if}
        {/if}
    </DialogContent>
</Dialog>
