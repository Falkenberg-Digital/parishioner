<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { t } from '@/lib/i18n';
    import { show as booking } from '@/routes/bookings';
    import { show as post } from '@/routes/posts';

    let {
        kind,
        record,
        fields,
    }: {
        kind: 'booking' | 'post';
        record: { id: number; title: string };
        fields: Record<string, unknown>;
    } = $props();

    // Each published field as public output writes it: text as it is, everything else as JSON.
    const shown = (value: unknown): string => (typeof value === 'string' ? value : JSON.stringify(value, null, 2));
    const back = $derived(kind === 'booking' ? booking(record.id) : post(record.id));
</script>

<AppHead title={`${t('previews.title')}: ${record.title}`} />

<div class="space-y-6">
    <Heading level={1} title={t('previews.title')} description={t('previews.description')} />
    <p>
        <Link href={back} class="inline-flex min-h-6 items-center font-medium underline underline-offset-4">{record.title}</Link>
    </p>
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-[max-content_1fr]" data-testid="preview-fields">
        {#each Object.entries(fields) as [name, value] (name)}
            <dt class="font-mono text-sm text-muted-foreground">{name}</dt>
            <dd class="min-w-0">
                <pre class="overflow-x-auto font-mono text-sm whitespace-pre-wrap" data-field={name}>{shown(value)}</pre>
            </dd>
        {/each}
    </dl>
</div>
