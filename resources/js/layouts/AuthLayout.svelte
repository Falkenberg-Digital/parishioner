<script lang="ts">
    import { t } from '@/lib/i18n';
    import type { Snippet } from 'svelte';
    import AuthLayout from '@/layouts/auth/AuthSimpleLayout.svelte';

    let {
        title = '',
        description = '',
        children,
    }: {
        title?: string;
        description?: string;
        children?: Snippet;
    } = $props();
</script>

<AuthLayout title={t(title)} description={t(description)}>
    {@render children?.()}
</AuthLayout>
