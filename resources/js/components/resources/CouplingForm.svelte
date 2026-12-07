<script lang="ts">
    // A new coupling: the room in use, the rooms that become unavailable, and whether the opposite
    // direction is made too. Each direction is saved as its own coupling (ADR-0047).
    import { router } from '@inertiajs/svelte';
    import ResourcesController from '@/actions/App/Adapters/Http/Resources/ResourcesController';
    import { Button } from '@/components/ui/button';
    import { DialogFooter } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n';

    type Room = { id: number; shortCode: string; name: string; building: number; active: boolean };

    let {
        rooms,
        buildings,
        reasonLimit,
        ondone,
    }: { rooms: Room[]; buildings: { id: number; name: string }[]; reasonLimit: number; ondone: () => void } = $props();

    const usable = $derived(rooms.filter((room) => room.active));
    let blocking = $state('');
    let chosen = $state<number[]>([]);
    let both = $state(true);
    let reason = $state('');
    let saving = $state(false);

    const label = (room: Room): string => `${room.shortCode} · ${room.name}`;
    const others = $derived(buildings.map((building) => ({ name: building.name, rooms: usable.filter((room) => room.building === building.id && String(room.id) !== blocking) })).filter((group) => group.rooms.length > 0));
    const preview = $derived(chosen.flatMap((id) => [`${blocking === '' ? '' : label(usable.find((room) => String(room.id) === blocking)!)} → ${label(usable.find((room) => room.id === id)!)}`, ...(both ? [`${label(usable.find((room) => room.id === id)!)} → ${blocking === '' ? '' : label(usable.find((room) => String(room.id) === blocking)!)}`] : [])]));

    function post(from: number, to: number): Promise<void> {
        return new Promise((resolve) =>
            router.post(ResourcesController.storeCoupling.form().action, { blocking: from, blocked: to, reason: reason.trim() === '' ? null : reason.trim() }, { preserveScroll: true, preserveState: true, onFinish: () => resolve() }),
        );
    }

    async function submit(event: SubmitEvent): Promise<void> {
        event.preventDefault();
        if (blocking === '' || chosen.length === 0) {
            return;
        }
        saving = true;
        for (const id of chosen) {
            await post(Number(blocking), id);
            if (both) {
                await post(id, Number(blocking));
            }
        }
        saving = false;
        ondone();
    }
</script>

<form class="grid gap-4" onsubmit={submit}>
    <div class="grid gap-1">
        <Label for="coupling-blocking">{t('resources.coupling.when_in_use')}</Label>
        <select id="coupling-blocking" required bind:value={blocking} onchange={() => (chosen = chosen.filter((id) => String(id) !== blocking))} class="h-9 rounded-md border border-input bg-background px-3 text-sm" data-test="coupling-blocking">
            <option value="" disabled>{t('resources.coupling.choose_room')}</option>
            {#each usable as room (room.id)}
                <option value={String(room.id)}>{label(room)}</option>
            {/each}
        </select>
    </div>
    <fieldset class="grid gap-1">
        <legend class="mb-1 text-sm leading-none font-medium">{t('resources.coupling.then_unavailable')}</legend>
        <div class="max-h-48 overflow-auto rounded-md border border-input" data-test="coupling-blocked">
            {#each others as group (group.name)}
                <p class="bg-muted/50 px-3 py-1 text-xs text-muted-foreground uppercase">{group.name}</p>
                {#each group.rooms as room (room.id)}
                    <label class="flex min-h-8 cursor-pointer items-center gap-2 px-3 text-sm hover:bg-accent">
                        <input type="checkbox" value={room.id} bind:group={chosen} />
                        {label(room)}
                    </label>
                {/each}
            {/each}
        </div>
    </fieldset>
    <label class="flex items-start gap-2 text-sm">
        <input type="checkbox" bind:checked={both} class="mt-1" />
        {t('resources.coupling.both_ways')}
    </label>
    <div class="grid gap-1">
        <Label for="coupling-reason">{t('resources.reason')}</Label>
        <Input id="coupling-reason" bind:value={reason} maxlength={reasonLimit} autocomplete="off" />
    </div>
    <div class="rounded-md border border-dashed bg-muted/30 p-3 text-sm" data-test="coupling-preview">
        {#if blocking !== '' && chosen.length > 0}
            {#each preview as line (line)}<p>{line}</p>{/each}
        {:else}
            <span class="text-muted-foreground">{t('resources.coupling.pick_one')}</span>
        {/if}
    </div>
    <DialogFooter>
        <Button type="button" variant="outline" onclick={ondone}>{t('common.cancel')}</Button>
        <Button type="submit" disabled={saving || blocking === '' || chosen.length === 0} data-test="save-entry">{t('common.save')}</Button>
    </DialogFooter>
</form>
