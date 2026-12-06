<script module lang="ts">
    import { index } from '@/routes/admin/accounts';

    export const layout = {
        breadcrumbs: [{ title: 'admin.accounts.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/admin/accounts';

    let {
        account,
        password,
    }: {
        account: { id: number; username: string; name: string | null };
        password: string;
    } = $props();
</script>

<AppHead title={t('admin.accounts.password_title')} />

<div class="max-w-xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('admin.accounts.password_title')}
        description={t('admin.accounts.password_description', {
            username: account.username,
        })}
    />

    <p
        class="rounded-lg border border-border bg-muted/50 p-4 text-center font-mono text-lg tracking-wider select-all"
        data-test="one-time-password"
    >
        {password}
    </p>

    <p class="text-sm text-muted-foreground">
        {t('admin.accounts.password_once')}
    </p>

    <Button variant="secondary" asChild>
        {#snippet children(props)}
            <Link href={show(account.id)} class={props.class}>
                {t('admin.accounts.back')}
            </Link>
        {/snippet}
    </Button>
</div>
