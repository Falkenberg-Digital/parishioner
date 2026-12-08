<script lang="ts">
    // Every info monitor address that opens none gets this page and nothing else (ADR-0101 item 6).
    import AppHead from '@/components/AppHead.svelte';
    import { t } from '@/lib/i18n';
</script>

<AppHead title={t('monitor.unavailable.title')} />

<main class="mx-auto max-w-xl space-y-3 p-6" data-test="monitor-unavailable">
    <h1 class="text-xl font-medium">{t('monitor.unavailable.title')}</h1>
    <p class="text-sm text-muted-foreground">{t('monitor.unavailable.text')}</p>
</main>
