<script lang="ts">
    // The address of a personal page right after it was issued: shown this once (ADR-0084 item 3).
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';

    let { title, issued }: { title: string; issued: { url: string; expiresAt: number } } = $props();
</script>

<div class="space-y-2 rounded-lg border border-border p-4 text-sm" role="status" data-test="issued-address">
    <p class="font-medium">{title}</p>
    <code class="block rounded bg-muted p-2 font-mono break-all" data-test="issued-url">{issued.url}</code>
    <p class="text-muted-foreground">{t('personal.issued.once', { expires: formatDateTime(issued.expiresAt, formatting()) })}</p>
</div>
