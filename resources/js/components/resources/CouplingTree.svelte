<script lang="ts">
    // The room couplings as a tree: one block per room that makes others unavailable while it is in
    // use, under the heading of its parish, folded by default. A room is added to a block, or the
    // opposite direction created, with one click; a coupling is removed with one click and can be
    // taken back. Each coupling is one directed row on the server (ADR-0047), saved on its own.
    import { router } from '@inertiajs/svelte';
    import { toast } from '@/components/ui/sonner';
    import ResourcesController from '@/actions/App/Adapters/Http/Resources/ResourcesController';
    import { Button } from '@/components/ui/button';
    import { ChevronRight, X } from '@/components/ui/icon';
    import { Input } from '@/components/ui/input';
    import { t } from '@/lib/i18n';

    type Room = { id: number; shortCode: string; name: string; building: number; active: boolean };
    type Building = { id: number; name: string; parish: number };
    type Parish = { id: number; name: string };
    type Coupling = { id: number; blocking: number; blocked: number; reason: string | null };

    let {
        rooms,
        buildings,
        parishes,
        couplings,
    }: { rooms: Room[]; buildings: Building[]; parishes: Parish[]; couplings: Coupling[] } = $props();

    let search = $state('');
    let parish = $state('');
    let opened = $state<Record<number, boolean>>({});
    let adding = $state<number | null>(null);
    let finding = $state('');

    const label = (id: number): string => {
        const room = rooms.find((own) => own.id === id);

        return room === undefined ? '' : `${room.shortCode} · ${room.name}`;
    };
    const buildingOf = (id: number): Building | undefined => buildings.find((own) => own.id === rooms.find((room) => room.id === id)?.building);
    const parishOf = (id: number): Parish | undefined => parishes.find((own) => own.id === buildingOf(id)?.parish);
    const couples = (blocking: number, blocked: number): boolean => couplings.some((own) => own.blocking === blocking && own.blocked === blocked);

    const groups = $derived.by(() => {
        const needle = search.trim().toLowerCase();
        const blocking = [...new Set(couplings.map((own) => own.blocking))]
            .filter((id) => parish === '' || String(parishOf(id)?.id) === parish)
            .filter((id) => needle === '' || [id, ...couplings.filter((own) => own.blocking === id).map((own) => own.blocked)].some((room) => label(room).toLowerCase().includes(needle)))
            .sort((a, b) => label(a).localeCompare(label(b)));
        const named = new Map<number, number[]>();
        for (const id of blocking) {
            const key = parishOf(id)?.id ?? 0;
            named.set(key, [...(named.get(key) ?? []), id]);
        }

        return [...named.entries()]
            .map(([key, ids]) => ({ name: parishes.find((own) => own.id === key)?.name ?? '', ids }))
            .sort((a, b) => a.name.localeCompare(b.name));
    });

    function free(blocking: number): Room[] {
        return rooms.filter((room) => room.active && room.id !== blocking && !couples(blocking, room.id));
    }

    function save(blocking: number, blocked: number, reason: string | null): Promise<void> {
        return new Promise((resolve) =>
            router.post(
                ResourcesController.storeCoupling.form().action,
                { blocking, blocked, reason },
                { preserveScroll: true, preserveState: true, onFinish: () => resolve() },
            ),
        );
    }

    async function add(blocking: number, blocked: number[]): Promise<void> {
        opened[blocking] = true;
        for (const id of blocked) {
            await save(blocking, id, null);
        }
    }

    function remove(coupling: Coupling): void {
        router.delete(ResourcesController.destroyCoupling.form(coupling.id).action, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () =>
                toast(t('resources.coupling.removed'), {
                    action: { label: t('resources.coupling.undo'), onClick: () => void save(coupling.blocking, coupling.blocked, coupling.reason) },
                }),
        });
    }

    function buildingsOf(options: Room[]): { name: string; rooms: Room[] }[] {
        const needle = finding.trim().toLowerCase();
        const named = options.filter((room) => needle === '' || label(room.id).toLowerCase().includes(needle));

        return buildings
            .map((building) => ({ name: building.name, rooms: named.filter((room) => room.building === building.id) }))
            .filter((group) => group.rooms.length > 0);
    }
</script>

<div class="space-y-3" data-test="coupling-tree">
    <div class="flex flex-wrap items-center gap-2">
        <Input class="min-w-48 flex-1" bind:value={search} placeholder={t('resources.coupling.search')} aria-label={t('resources.coupling.search')} data-test="coupling-search" />
        <select
            bind:value={parish}
            aria-label={t('resources.coupling.parish')}
            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
        >
            <option value="">{t('resources.coupling.all_parishes')}</option>
            {#each parishes as own (own.id)}
                <option value={String(own.id)}>{own.name}</option>
            {/each}
        </select>
        <Button type="button" variant="outline" size="sm" onclick={() => (opened = Object.fromEntries(groups.flatMap((group) => group.ids).map((id) => [id, true])))}>{t('resources.coupling.expand_all')}</Button>
        <Button type="button" variant="outline" size="sm" onclick={() => (opened = {})}>{t('resources.coupling.collapse_all')}</Button>
    </div>

    {#if groups.length === 0}
        <p class="text-sm text-muted-foreground">{t('resources.coupling.none_found')}</p>
    {:else}
        <div class="divide-y divide-border rounded-lg border border-border">
            {#each groups as group (group.name)}
                <div>
                    <p class="bg-muted/50 px-3 py-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase" data-test="coupling-parish">{group.name}</p>
                    {#each group.ids as id (id)}
                        {@const branches = couplings.filter((own) => own.blocking === id)}
                        {@const offered = free(id)}
                        <details class="group border-t border-border px-3 first:border-t-0" open={opened[id] || search.trim() !== ''} ontoggle={(event) => (opened[id] = event.currentTarget.open)} data-test="coupling-group">
                            <summary class="flex cursor-pointer list-none items-center gap-2 py-2 [&::-webkit-details-marker]:hidden">
                                <ChevronRight class="size-4 text-muted-foreground transition-transform group-open:rotate-90" aria-hidden="true" />
                                <span class="font-medium">{label(id)}</span>
                                <span class="rounded-full bg-muted px-2 text-xs text-muted-foreground">{t('resources.coupling.count', { count: String(branches.length) })}</span>
                            </summary>
                            <ul class="mb-2 ml-2">
                                {#each branches as coupling (coupling.id)}
                                    <li class="relative flex flex-wrap items-center gap-3 py-1 pl-7 before:absolute before:top-0 before:bottom-1/2 before:left-0 before:w-4 before:rounded-bl-lg before:border-b-2 before:border-l-2 before:border-border not-last:after:absolute not-last:after:top-1/2 not-last:after:-bottom-1/2 not-last:after:left-0 not-last:after:border-l-2 not-last:after:border-border" data-test="coupling">
                                        <span class="text-sm">{label(coupling.blocked)}</span>
                                        {#if coupling.reason !== null}
                                            <span class="text-xs text-muted-foreground">{coupling.reason}</span>
                                        {/if}
                                        <span class="flex-1"></span>
                                        {#if !couples(coupling.blocked, id)}
                                            <Button type="button" variant="outline" size="sm" onclick={() => save(coupling.blocked, id, coupling.reason)} data-test="couple-back">
                                                {t('resources.coupling.mutual')}
                                            </Button>
                                        {/if}
                                        <Button type="button" variant="outline" size="icon" aria-label={t('resources.coupling.remove', { room: label(coupling.blocked) })} onclick={() => remove(coupling)} data-test="remove-coupling">
                                            <X class="size-4" aria-hidden="true" />
                                        </Button>
                                    </li>
                                {/each}
                            </ul>
                            <div class="relative mb-2 ml-9">
                                {#if offered.length > 0}
                                    <Button type="button" variant="outline" size="sm" class="border-dashed" onclick={() => { finding = ''; adding = adding === id ? null : id; }} data-test="add-to-coupling">
                                        {t('resources.coupling.add_room')}
                                    </Button>
                                    {#if adding === id}
                                        <div class="absolute top-9 left-0 z-20 w-72 rounded-md border bg-popover p-2 text-popover-foreground shadow-md">
                                            <Input bind:value={finding} placeholder={t('resources.coupling.search')} aria-label={t('resources.coupling.search')} class="mb-1 h-8" />
                                            <div class="max-h-56 overflow-auto">
                                                {#each buildingsOf(offered) as building (building.name)}
                                                    <div class="mt-1 flex items-center justify-between px-2 text-xs text-muted-foreground uppercase">
                                                        <span>{building.name}</span>
                                                        <label class="flex items-center gap-1 normal-case">
                                                            <input type="checkbox" onchange={() => { adding = null; void add(id, building.rooms.map((room) => room.id)); }} />
                                                            {t('resources.coupling.all')}
                                                        </label>
                                                    </div>
                                                    {#each building.rooms as room (room.id)}
                                                        <label class="flex min-h-8 cursor-pointer items-center gap-2 rounded px-2 text-sm hover:bg-accent">
                                                            <input type="checkbox" onchange={() => { adding = null; void add(id, [room.id]); }} />
                                                            {label(room.id)}
                                                        </label>
                                                    {/each}
                                                {/each}
                                            </div>
                                        </div>
                                    {/if}
                                {:else}
                                    <span class="text-xs text-muted-foreground">{t('resources.coupling.all_coupled')}</span>
                                {/if}
                            </div>
                        </details>
                    {/each}
                </div>
            {/each}
        </div>
    {/if}
</div>
