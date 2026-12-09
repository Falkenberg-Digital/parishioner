<script lang="ts">
    // The account's exports made in the background (INT-EXP-020, NFR-OPS-015, ADR-0103 items 6 and
    // 7): each with its state, size and the day it is removed; a ready one is downloaded as a file.
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { destroy, show } from '@/routes/exports';

    type File = { id: number; title: string; format: string; state: 'queued' | 'ready' | 'failed'; name: string | null; rows: number; bytes: number; created: number; expires: number; downloaded: number | null };

    let { files, days }: { files: File[]; days: number } = $props();

    const tones = { queued: 'info', ready: 'success', failed: 'danger' } as const;
    const kilobytes = (bytes: number): number => Math.max(1, Math.round(bytes / 1024));
</script>

<AppHead title={t('exports.mine')} />

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} title={t('exports.mine')} description={t('exports.mine_description', { days })} />

    {#if files.length === 0}
        <p class="text-sm text-muted-foreground" data-test="no-exports">{t('exports.none')}</p>
    {:else}
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each files as file (file.id)}
                <li class="flex flex-wrap items-center justify-between gap-4 p-4" data-test="export-file">
                    <div class="space-y-1 text-sm">
                        <p class="flex flex-wrap items-center gap-2 font-medium">
                            {file.title} · {t(`exports.formats.${file.format}`)}
                            <StatusBadge label={t(`exports.state.${file.state}`)} tone={tones[file.state]} />
                        </p>
                        <p class="text-muted-foreground">
                            {t('exports.file_dates', { created: formatDateTime(file.created, formatting()), expires: formatDateTime(file.expires, formatting()) })}
                        </p>
                        {#if file.state === 'ready'}
                            <p class="text-muted-foreground">{t('exports.file_size', { rows: file.rows, kilobytes: kilobytes(file.bytes) })}</p>
                        {/if}
                    </div>
                    <div class="flex gap-2">
                        {#if file.state === 'ready'}
                            <Button href={show(file.id).url} variant="outline" size="sm" data-test="download">{t('exports.download')}</Button>
                        {/if}
                        <Button variant="destructive" size="sm" onclick={() => router.delete(destroy(file.id).url, { preserveScroll: true })} data-test="delete-export">
                            {t('exports.delete')}
                        </Button>
                    </div>
                </li>
            {/each}
        </ul>
    {/if}
</div>
