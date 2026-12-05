<script lang="ts">
    import { t } from '@/lib/i18n';
    import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
    import { CircleAlert } from '@/components/ui/icon';

    let {
        errors = [],
        title = t('common.error_title'),
    }: {
        errors: string[];
        title?: string;
    } = $props();

    const uniqueErrors = $derived([...new Set(errors)]);
</script>

<Alert variant="destructive">
    <CircleAlert class="size-4" />
    <AlertTitle>{title}</AlertTitle>
    <AlertDescription>
        <ul class="list-inside list-disc text-sm">
            {#each uniqueErrors as error (error)}
                <li>{t(error)}</li>
            {/each}
        </ul>
    </AlertDescription>
</Alert>
