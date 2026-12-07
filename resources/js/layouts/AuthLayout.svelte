<script lang="ts">
    import { page } from '@inertiajs/svelte';
    import { t } from '@/lib/i18n';
    import type { Snippet } from 'svelte';
    import AuthLayout from '@/layouts/auth/AuthSimpleLayout.svelte';

    let {
        title = '',
        description = '',
        tenantTitle = '',
        children,
    }: {
        title?: string;
        /** Heading used instead of the title where the host's tenant is known; takes `:tenant` (ADR-0091). */
        tenantTitle?: string;
        description?: string;
        children?: Snippet;
    } = $props();

    const heading = $derived(
        tenantTitle && page.props.tenantName
            ? t(tenantTitle, { tenant: page.props.tenantName })
            : t(title),
    );
</script>

<AuthLayout title={heading} description={description ? t(description) : ''}>
    {@render children?.()}
</AuthLayout>
