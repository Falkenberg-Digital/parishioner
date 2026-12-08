<script module lang="ts">
    import { index } from '@/routes/release-notes';

    export const layout = {
        breadcrumbs: [{ title: 'release_notes.title', href: index() }],
    };
</script>

<script lang="ts">
    // The details of one release note (FR-NTF-026 criterion 2, ADR-0096 item 14).
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { formatDayRange, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import type { ReleaseNoteEntry } from '@/lib/notices';

    let { note }: { note: ReleaseNoteEntry & { details: string } } = $props();

    const format = $derived(formatting());
</script>

<AppHead title={note.title} />

<article class="space-y-4 px-4 py-6">
    <Heading level={1} title={note.title} description={formatDayRange(note.date, note.date, format)} />
    <p class="text-sm font-medium">{note.summary}</p>
    <p class="max-w-prose text-sm whitespace-pre-line" data-test="release-note-details">{note.details}</p>
    <p class="text-sm"><Link href={index()} class="inline-flex min-h-6 items-center underline underline-offset-4">{t('release_notes.all')}</Link></p>
</article>
