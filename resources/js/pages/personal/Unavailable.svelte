<script lang="ts">
    // Every address of a personal page that opens none gets this page and nothing else (ADR-0084 item 11).
    import AppHead from '@/components/AppHead.svelte';
    import { t } from '@/lib/i18n';
</script>

<AppHead title={t('personal.unavailable.title')} />

<main class="mx-auto max-w-xl space-y-3 p-6" data-test="personal-unavailable">
    <h1 class="text-xl font-medium">{t('personal.unavailable.title')}</h1>
    <p class="text-sm text-muted-foreground">{t('personal.unavailable.text')}</p>
</main>
