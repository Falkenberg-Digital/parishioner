<script module lang="ts">
    import { index } from '@/routes/release-notes';

    export const layout = {
        breadcrumbs: [{ title: 'release_notes.title', href: index() }],
    };
</script>

<script lang="ts">
    // The release notes (FR-NTF-026 to FR-NTF-029, ADR-0096 item 14): newest first, each with its
    // date, title, summary and a link to its details; the ones not seen before are marked as text.
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { formatDayRange, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import type { ReleaseNoteEntry } from '@/lib/notices';
    import { show } from '@/routes/release-notes';

    let { notes }: { notes: ReleaseNoteEntry[] } = $props();

    const format = $derived(formatting());
</script>

<AppHead title={t('release_notes.title')} />

<div class="space-y-6 px-4 py-6">
    <Heading level={1} title={t('release_notes.title')} description={t('release_notes.description')} />

    <ul class="space-y-4">
        {#each notes as note (note.key)}
            <li class="space-y-1" data-test="release-note">
                <h2 class="text-base font-medium">
                    <Link href={show(note.key)} class="inline-flex min-h-6 items-center underline underline-offset-4">{note.title}</Link>
                    {#if note.new}
                        <span class="ms-2 text-xs font-semibold" data-test="release-note-new">{t('release_notes.new')}</span>
                    {/if}
                </h2>
                <p class="text-sm text-muted-foreground"><time datetime={note.date}>{formatDayRange(note.date, note.date, format)}</time></p>
                <p class="text-sm">{note.summary}</p>
            </li>
        {/each}
    </ul>
</div>
