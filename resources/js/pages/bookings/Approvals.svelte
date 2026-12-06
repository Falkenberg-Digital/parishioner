<script module lang="ts">
    import { index } from '@/routes/approvals';

    export const layout = {
        breadcrumbs: [{ title: 'approvals.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { approvalState } from '@/lib/bookings';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/bookings';

    type Entry = {
        id: number;
        kind: string;
        title: string;
        start: number;
        end: number;
        rooms: string[];
        equipment: string[];
        roomApproval: string;
        equipmentApproval: string;
        groups: string[];
        conflicts: string[];
    };

    let { entries }: { entries: Entry[] } = $props();
</script>

<AppHead title={t('approvals.title')} />

<div class="max-w-5xl space-y-6 p-4">
    <Heading level={1} title={t('approvals.title')} description={t('approvals.description')} />

    {#if entries.length === 0}
        <p class="text-sm text-muted-foreground">{t('approvals.none')}</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">{t('approvals.title')}</caption>
                <thead class="border-b border-border">
                    <tr>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.start')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.title')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.rooms')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.field.equipment')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('bookings.approval.group.rooms')}</th>
                        <th scope="col" class="py-2 font-medium">{t('bookings.approval.group.equipment')}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each entries as entry (entry.id)}
                        <tr data-test="approval-entry">
                            <td class="py-2 pr-4 align-top whitespace-nowrap">{formatDateTime(entry.start, formatting())}</td>
                            <td class="py-2 pr-4 align-top">
                                <Link
                                    href={show(entry.id)}
                                    class="inline-flex min-h-6 items-center font-medium underline underline-offset-4"
                                >
                                    {entry.title}
                                </Link>
                                {#if entry.conflicts.length > 0}
                                    <p class="text-muted-foreground">{t('approvals.blocked')}</p>
                                    <ul class="list-disc pl-5" data-test="approval-conflicts">
                                        {#each entry.conflicts as conflict, index (index)}
                                            <li>{conflict}</li>
                                        {/each}
                                    </ul>
                                {/if}
                            </td>
                            <td class="py-2 pr-4 align-top font-mono">{entry.rooms.join(', ')}</td>
                            <td class="py-2 pr-4 align-top">{entry.equipment.join(', ')}</td>
                            {#each [entry.roomApproval, entry.equipmentApproval] as approval, index (index)}
                                {@const shown = approvalState(approval)}
                                <td class="py-2 pr-4 align-top">
                                    <StatusBadge label={t(shown.label)} tone={shown.tone} />
                                </td>
                            {/each}
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>
