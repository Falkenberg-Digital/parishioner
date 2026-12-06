<script module lang="ts">
    import { index } from '@/routes/resources';

    export const layout = {
        breadcrumbs: [{ title: 'resources.title', href: index() }],
    };
</script>

<script lang="ts">
    // The resource catalog (FR-BKG-001 to FR-BKG-010, ADR-0047): buildings, room groups, rooms,
    // equipment and couplings. Every resource shows its name or code next to its colour, so colour
    // is never the only difference (FR-BKG-005 criterion 3).
    import { Form } from '@inertiajs/svelte';
    import ResourcesController from '@/actions/App/Adapters/Http/Resources/ResourcesController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import EntryControls from '@/components/resources/EntryControls.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { t } from '@/lib/i18n';

    type Parish = { id: number; name: string; shortCode: string; active: boolean };
    type Building = {
        id: number;
        parish: number;
        name: string;
        site: string;
        colour: string | null;
        active: boolean;
    };
    type Group = {
        id: number;
        name: string | null;
        kind: 'standard' | 'equipment';
        active: boolean;
    };
    type Room = {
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
    type Equipment = {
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
    }: {
        parishes: Parish[];
        buildings: Building[];
        groups: Group[];
        rooms: Room[];
        equipment: Equipment[];
        couplings: Coupling[];
        limits: { name: number; shortCode: number; buffer: number; reason: number };
    } = $props();

    const select =
        'h-9 rounded-md border border-input bg-background px-3 text-sm';

    function groupName(group: Group): string {
        return group.name ?? t('resources.equipment_group');
    }

    function parishOf(building: Building): Parish | undefined {
        return parishes.find((parish) => parish.id === building.parish);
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

{#snippet colourField(id: string, value: string | null, error: string | undefined)}
    <div class="grid gap-1">
        <Label for={id}>{t('resources.colour')}</Label>
        <Input
            {id}
            name="colour"
            value={value ?? ''}
            maxlength={7}
            autocomplete="off"
            class="w-28 font-mono"
            aria-describedby={`${id}-hint`}
        />
        <span id={`${id}-hint`} class="max-w-40 text-xs text-muted-foreground">
            {t('resources.colour_hint')}
        </span>
        <InputError message={error} />
    </div>
{/snippet}

{#snippet approvalField(id: string, checked: boolean)}
    <label for={id} class="flex min-h-9 items-center gap-2 text-sm">
        <input
            {id}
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

<div class="max-w-5xl space-y-10 p-4">
    <Heading
        level={1}
        title={t('resources.title')}
        description={t('resources.description')}
    />

    <section class="space-y-4" aria-labelledby="buildings-heading">
        <h2 id="buildings-heading" class="text-base font-medium">
            {t('resources.buildings')}
        </h2>
        {#if buildings.length > 0}
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each buildings as building, position (building.id)}
                    <li class="space-y-3 p-4" data-test="building">
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            {@render swatch(building.colour)}
                            <span>{parishOf(building)?.name}</span>
                            {@render inactive(building.active)}
                        </div>
                        <Form
                            {...ResourcesController.updateBuilding.form(building.id)}
                            class="flex flex-wrap items-end gap-3"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                <div class="grid gap-1">
                                    <Label for={`building-name-${building.id}`}>
                                        {t('resources.name')}
                                    </Label>
                                    <Input
                                        id={`building-name-${building.id}`}
                                        name="name"
                                        value={building.name}
                                        required
                                        maxlength={limits.name}
                                        autocomplete="off"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div class="grid gap-1">
                                    <Label for={`building-site-${building.id}`}>
                                        {t('resources.site')}
                                    </Label>
                                    <Input
                                        id={`building-site-${building.id}`}
                                        name="site"
                                        value={building.site}
                                        required
                                        maxlength={limits.name}
                                        autocomplete="off"
                                    />
                                    <InputError message={errors.site} />
                                </div>
                                {@render colourField(`building-colour-${building.id}`, building.colour, errors.colour)}
                                <Button type="submit" variant="outline" disabled={processing}>
                                    {t('common.save')}
                                </Button>
                            {/snippet}
                        </Form>
                        <EntryControls
                            name={building.name}
                            {position}
                            count={buildings.length}
                            active={building.active}
                            move={ResourcesController.moveBuilding.form(building.id)}
                            activate={ResourcesController.activateBuilding.form(building.id)}
                        />
                    </li>
                {/each}
            </ul>
        {/if}
        <Form
            {...ResourcesController.storeBuilding.form()}
            class="space-y-3 rounded-lg border border-border p-4"
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <h3 class="text-sm font-medium">{t('resources.add_building')}</h3>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="grid gap-1">
                        <Label for="new-building-parish">{t('resources.parish')}</Label>
                        <select id="new-building-parish" name="parish" required class={select}>
                            {#each activeParishes as parish (parish.id)}
                                <option value={String(parish.id)}>{parish.name}</option>
                            {/each}
                        </select>
                        <InputError message={errors.parish} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-building-name">{t('resources.name')}</Label>
                        <Input
                            id="new-building-name"
                            name="name"
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="new-building-site">{t('resources.site')}</Label>
                        <Input
                            id="new-building-site"
                            name="site"
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.site} />
                    </div>
                    {@render colourField('new-building-colour', null, errors.colour)}
                    <Button type="submit" disabled={processing} data-test="add-building">
                        {t('resources.add_building')}
                    </Button>
                </div>
            {/snippet}
        </Form>
    </section>

    <section class="space-y-4" aria-labelledby="groups-heading">
        <h2 id="groups-heading" class="text-base font-medium">
            {t('resources.groups')}
        </h2>
        <p class="text-sm text-muted-foreground">{t('resources.groups_description')}</p>
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each groups as group, position (group.id)}
                <li class="flex flex-wrap items-end gap-3 p-4" data-test="group">
                    {#if group.kind === 'equipment'}
                        <span class="min-h-9 py-2 text-sm">{groupName(group)}</span>
                    {:else}
                        <Form
                            {...ResourcesController.updateGroup.form(group.id)}
                            class="flex flex-wrap items-end gap-3"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                <div class="grid gap-1">
                                    <Label for={`group-name-${group.id}`}>
                                        {t('resources.name')}
                                    </Label>
                                    <Input
                                        id={`group-name-${group.id}`}
                                        name="name"
                                        value={group.name}
                                        required
                                        maxlength={limits.name}
                                        autocomplete="off"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <Button type="submit" variant="outline" disabled={processing}>
                                    {t('common.save')}
                                </Button>
                            {/snippet}
                        </Form>
                    {/if}
                    {@render inactive(group.active)}
                    <EntryControls
                        name={groupName(group)}
                        {position}
                        count={groups.length}
                        active={group.active}
                        move={ResourcesController.moveGroup.form(group.id)}
                        activate={group.kind === 'equipment'
                            ? null
                            : ResourcesController.activateGroup.form(group.id)}
                    />
                </li>
            {/each}
        </ul>
        <Form
            {...ResourcesController.storeGroup.form()}
            class="flex flex-wrap items-end gap-3 rounded-lg border border-border p-4"
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <div class="grid gap-1">
                    <Label for="new-group-name">{t('resources.add_group')}</Label>
                    <Input
                        id="new-group-name"
                        name="name"
                        required
                        maxlength={limits.name}
                        autocomplete="off"
                    />
                    <InputError message={errors.name} />
                </div>
                <Button type="submit" disabled={processing} data-test="add-group">
                    {t('resources.add_group')}
                </Button>
            {/snippet}
        </Form>
    </section>

    {#snippet roomFields(room: Room | null, errors: Record<string, string | undefined>)}
        {@const key = room === null ? 'new' : String(room.id)}
        <div class="grid gap-1">
            <Label for={`room-code-${key}`}>{t('resources.short_code')}</Label>
            <Input
                id={`room-code-${key}`}
                name="short_code"
                value={room?.shortCode ?? ''}
                required
                maxlength={limits.shortCode}
                autocomplete="off"
                class="w-32 font-mono uppercase"
            />
            <InputError message={errors.short_code} />
        </div>
        <div class="grid gap-1">
            <Label for={`room-name-${key}`}>{t('resources.name')}</Label>
            <Input
                id={`room-name-${key}`}
                name="name"
                value={room?.name ?? ''}
                required
                maxlength={limits.name}
                autocomplete="off"
            />
            <InputError message={errors.name} />
        </div>
        <div class="grid gap-1">
            <Label for={`room-building-${key}`}>{t('resources.building')}</Label>
            <select
                id={`room-building-${key}`}
                name="building"
                required
                value={room === null ? undefined : String(room.building)}
                class={select}
            >
                {#each buildingsFor(room) as building (building.id)}
                    <option value={String(building.id)}>{building.name}</option>
                {/each}
            </select>
            <InputError message={errors.building} />
        </div>
        <div class="grid gap-1">
            <Label for={`room-group-${key}`}>{t('resources.group')}</Label>
            <select
                id={`room-group-${key}`}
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
        <div class="grid gap-1">
            <Label for={`room-before-${key}`}>{t('resources.buffer_before')}</Label>
            <Input
                id={`room-before-${key}`}
                name="buffer_before"
                type="number"
                min={0}
                max={limits.buffer}
                value={String(room?.bufferBefore ?? 0)}
                required
                class="w-24"
            />
            <InputError message={errors.buffer_before} />
        </div>
        <div class="grid gap-1">
            <Label for={`room-after-${key}`}>{t('resources.buffer_after')}</Label>
            <Input
                id={`room-after-${key}`}
                name="buffer_after"
                type="number"
                min={0}
                max={limits.buffer}
                value={String(room?.bufferAfter ?? 0)}
                required
                class="w-24"
            />
            <InputError message={errors.buffer_after} />
        </div>
        {@render colourField(`room-colour-${key}`, room?.colour ?? null, errors.colour)}
        {@render approvalField(`room-approval-${key}`, room?.approvalRequired ?? false)}
    {/snippet}

    <section class="space-y-4" aria-labelledby="rooms-heading">
        <h2 id="rooms-heading" class="text-base font-medium">{t('resources.rooms')}</h2>
        <p class="text-sm text-muted-foreground">{t('resources.rooms_description')}</p>
        {#if rooms.length > 0}
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each rooms as room, position (room.id)}
                    <li id={`room-${room.id}`} class="space-y-3 p-4" data-test="room">
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            {@render swatch(room.colour)}
                            <span class="font-mono">{room.shortCode}</span>
                            {@render inactive(room.active)}
                        </div>
                        <Form
                            {...ResourcesController.updateRoom.form(room.id)}
                            class="flex flex-wrap items-end gap-3"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                {@render roomFields(room, errors)}
                                <Button type="submit" variant="outline" disabled={processing}>
                                    {t('common.save')}
                                </Button>
                            {/snippet}
                        </Form>
                        <EntryControls
                            name={room.shortCode}
                            {position}
                            count={rooms.length}
                            active={room.active}
                            move={ResourcesController.moveRoom.form(room.id)}
                            activate={ResourcesController.activateRoom.form(room.id)}
                        />
                    </li>
                {/each}
            </ul>
        {/if}
        {#if buildings.some((building) => building.active) && groupsFor(null).length > 0}
            <Form
                {...ResourcesController.storeRoom.form()}
                class="space-y-3 rounded-lg border border-border p-4"
                resetOnSuccess
            >
                {#snippet children({ errors, processing })}
                    <h3 class="text-sm font-medium">{t('resources.add_room')}</h3>
                    <div class="flex flex-wrap items-end gap-3">
                        {@render roomFields(null, errors)}
                        <Button type="submit" disabled={processing} data-test="add-room">
                            {t('resources.add_room')}
                        </Button>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {t('resources.short_code_hint')}
                    </p>
                {/snippet}
            </Form>
        {:else}
            <p class="text-sm text-muted-foreground">{t('resources.room_needs')}</p>
        {/if}
    </section>

    {#snippet equipmentFields(piece: Equipment | null, errors: Record<string, string | undefined>)}
        {@const key = piece === null ? 'new' : String(piece.id)}
        <div class="grid gap-1">
            <Label for={`equipment-name-${key}`}>{t('resources.name')}</Label>
            <Input
                id={`equipment-name-${key}`}
                name="name"
                value={piece?.name ?? ''}
                required
                maxlength={limits.name}
                autocomplete="off"
            />
            <InputError message={errors.name} />
        </div>
        <div class="grid gap-1">
            <Label for={`equipment-room-${key}`}>{t('resources.attached_to')}</Label>
            <select
                id={`equipment-room-${key}`}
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
        {@render colourField(`equipment-colour-${key}`, piece?.colour ?? null, errors.colour)}
        {@render approvalField(`equipment-approval-${key}`, piece?.approvalRequired ?? false)}
    {/snippet}

    <section class="space-y-4" aria-labelledby="equipment-heading">
        <h2 id="equipment-heading" class="text-base font-medium">
            {t('resources.equipment')}
        </h2>
        <p class="text-sm text-muted-foreground">{t('resources.equipment_description')}</p>
        {#if equipment.length > 0}
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each equipment as piece, position (piece.id)}
                    <li id={`equipment-${piece.id}`} class="space-y-3 p-4" data-test="equipment">
                        <div class="flex flex-wrap items-center gap-2 text-sm">
                            {@render swatch(piece.colour)}
                            <span>{piece.name}</span>
                            {@render inactive(piece.active)}
                        </div>
                        <Form
                            {...ResourcesController.updateEquipment.form(piece.id)}
                            class="flex flex-wrap items-end gap-3"
                            options={{ preserveScroll: true }}
                        >
                            {#snippet children({ errors, processing })}
                                {@render equipmentFields(piece, errors)}
                                <Button type="submit" variant="outline" disabled={processing}>
                                    {t('common.save')}
                                </Button>
                            {/snippet}
                        </Form>
                        <EntryControls
                            name={piece.name}
                            {position}
                            count={equipment.length}
                            active={piece.active}
                            move={ResourcesController.moveEquipment.form(piece.id)}
                            activate={ResourcesController.activateEquipment.form(piece.id)}
                        />
                    </li>
                {/each}
            </ul>
        {/if}
        <Form
            {...ResourcesController.storeEquipment.form()}
            class="space-y-3 rounded-lg border border-border p-4"
            resetOnSuccess
        >
            {#snippet children({ errors, processing })}
                <h3 class="text-sm font-medium">{t('resources.add_equipment')}</h3>
                <div class="flex flex-wrap items-end gap-3">
                    {@render equipmentFields(null, errors)}
                    <Button type="submit" disabled={processing} data-test="add-equipment">
                        {t('resources.add_equipment')}
                    </Button>
                </div>
            {/snippet}
        </Form>
    </section>

    <section class="space-y-4" aria-labelledby="couplings-heading">
        <h2 id="couplings-heading" class="text-base font-medium">
            {t('resources.couplings')}
        </h2>
        <p class="text-sm text-muted-foreground">{t('resources.couplings_description')}</p>
        {#if couplings.length > 0}
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each couplings as coupling (coupling.id)}
                    <li class="space-y-3 p-4" data-test="coupling">
                        <p class="text-sm">
                            {t('resources.coupling_rule', {
                                blocking: roomLabel(coupling.blocking),
                                blocked: roomLabel(coupling.blocked),
                            })}
                        </p>
                        <div class="flex flex-wrap items-end gap-3">
                            <Form
                                {...ResourcesController.updateCoupling.form(coupling.id)}
                                class="flex flex-wrap items-end gap-3"
                                options={{ preserveScroll: true }}
                            >
                                {#snippet children({ errors, processing })}
                                    <div class="grid gap-1">
                                        <Label for={`coupling-reason-${coupling.id}`}>
                                            {t('resources.reason')}
                                        </Label>
                                        <Input
                                            id={`coupling-reason-${coupling.id}`}
                                            name="reason"
                                            value={coupling.reason ?? ''}
                                            maxlength={limits.reason}
                                            autocomplete="off"
                                        />
                                        <InputError message={errors.reason} />
                                    </div>
                                    <Button type="submit" variant="outline" disabled={processing}>
                                        {t('common.save')}
                                    </Button>
                                {/snippet}
                            </Form>
                            <Form
                                {...ResourcesController.destroyCoupling.form(coupling.id)}
                                options={{ preserveScroll: true }}
                            >
                                <Button type="submit" variant="outline">
                                    {t('resources.remove_coupling')}
                                </Button>
                            </Form>
                        </div>
                    </li>
                {/each}
            </ul>
        {/if}
        {#if roomsFor(null).length > 1}
            <Form
                {...ResourcesController.storeCoupling.form()}
                class="space-y-3 rounded-lg border border-border p-4"
                resetOnSuccess
            >
                {#snippet children({ errors, processing })}
                    <h3 class="text-sm font-medium">{t('resources.add_coupling')}</h3>
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="grid gap-1">
                            <Label for="new-coupling-blocking">{t('resources.blocking_room')}</Label>
                            <select id="new-coupling-blocking" name="blocking" required class={select}>
                                {#each roomsFor(null) as room (room.id)}
                                    <option value={String(room.id)}>{roomLabel(room.id)}</option>
                                {/each}
                            </select>
                            <InputError message={errors.blocking ?? errors.room} />
                        </div>
                        <div class="grid gap-1">
                            <Label for="new-coupling-blocked">{t('resources.blocked_room')}</Label>
                            <select id="new-coupling-blocked" name="blocked" required class={select}>
                                {#each roomsFor(null) as room (room.id)}
                                    <option value={String(room.id)}>{roomLabel(room.id)}</option>
                                {/each}
                            </select>
                            <InputError message={errors.blocked} />
                        </div>
                        <div class="grid gap-1">
                            <Label for="new-coupling-reason">{t('resources.reason')}</Label>
                            <Input
                                id="new-coupling-reason"
                                name="reason"
                                maxlength={limits.reason}
                                autocomplete="off"
                            />
                            <InputError message={errors.reason} />
                        </div>
                        <Button type="submit" disabled={processing} data-test="add-coupling">
                            {t('resources.add_coupling')}
                        </Button>
                    </div>
                {/snippet}
            </Form>
        {/if}
    </section>
</div>
