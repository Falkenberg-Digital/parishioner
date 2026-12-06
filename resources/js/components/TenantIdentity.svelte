<script lang="ts">
    // The tenant and the parishes in reach, on every signed-in page (NFR-TEN-012, ADR-0041 item 2).
    import { page } from '@inertiajs/svelte';
    import { t } from '@/lib/i18n';
    import { parishReach } from '@/lib/tenant';

    const tenant = $derived(page.props.tenant);
    const reach = $derived(tenant === null ? '' : parishReach(tenant, page.props.i18n.locale, t('shell.all_parishes')));
</script>

{#if tenant}
    <section
        aria-label={t('shell.context')}
        class="min-w-0 text-right text-sm leading-tight"
        data-test="tenant-identity"
    >
        <p class="font-medium break-words">{tenant.name}</p>
        {#if reach !== ''}
            <p class="text-muted-foreground break-words">{reach}</p>
        {/if}
    </section>
{/if}
