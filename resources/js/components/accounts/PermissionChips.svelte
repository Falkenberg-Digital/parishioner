<script lang="ts">
    // The permissions of one account as grouped chips (ADR-0038 item 2 keeps the keys): a solid chip
    // is a whole group, a dashed one part of it, and a click lists what is allowed and what is not.
    // Every right at once reads "all permissions".
    import { Check } from '@/components/ui/icon';
    import { t } from '@/lib/i18n';
    import { allGranted, summarise } from '@/lib/permissions';
    import { cn } from '@/lib/utils';

    let { permissions, id }: { permissions: string[]; id: string } = $props();

    let open = $state<string | null>(null);
    const groups = $derived(summarise(permissions));
    const shown = $derived(groups.find((group) => group.key === open));
</script>

{#if permissions.length === 0}
    <span class="text-muted-foreground">{t('admin.accounts.no_permissions')}</span>
{:else if allGranted(permissions)}
    <span class="inline-flex rounded-full bg-foreground px-3 py-0.5 text-xs text-background" data-test="permissions-all">{t('admin.accounts.all_permissions')}</span>
{:else}
    <div class="grid gap-2" data-test="permission-groups">
        <div class="flex flex-wrap gap-1.5">
            {#each groups as group (group.key)}
                <button
                    type="button"
                    aria-expanded={open === group.key}
                    aria-controls={`${id}-detail`}
                    class={cn('inline-flex min-h-6 items-center gap-1.5 rounded-full border px-3 text-xs hover:bg-accent', group.granted.length < group.permissions.length && 'border-dashed')}
                    onclick={() => (open = open === group.key ? null : group.key)}
                    data-test="permission-group"
                >
                    {t(`admin.accounts.permission_group.${group.key}`)}
                    <span class="text-muted-foreground">{group.granted.length}/{group.permissions.length}</span>
                </button>
            {/each}
        </div>
        <ul id={`${id}-detail`} class="space-y-0.5 text-sm whitespace-normal" hidden={shown === undefined}>
            {#if shown}
                {#each shown.permissions as permission (permission)}
                    <li class="flex items-center gap-2" data-test="permission">
                        {#if shown.granted.includes(permission)}
                            <Check class="size-4" aria-hidden="true" />
                            <span class="sr-only">{t('admin.accounts.permission_allowed')}</span>
                        {:else}
                            <span class="w-4 text-center text-muted-foreground" aria-hidden="true">–</span>
                            <span class="sr-only">{t('admin.accounts.permission_missing')}</span>
                        {/if}
                        <span class={shown.granted.includes(permission) ? '' : 'text-muted-foreground'}>{t(`permission.${permission}`)}</span>
                    </li>
                {/each}
            {/if}
        </ul>
    </div>
{/if}
