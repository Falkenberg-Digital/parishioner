<script lang="ts">
    // One post in an editorial view (FR-PUB-015 criterion 3, FR-PUB-032 criterion 3): its title,
    // lead and image, its state in words, its period and its fixed position. A post that is finished
    // but not yet active says so with its start (FR-PUB-012).
    import { Link } from '@inertiajs/svelte';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { formatDate, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { boundText } from '@/lib/posts';
    import type { PostRow } from '@/lib/posts';
    import { show } from '@/routes/posts';

    let { post }: { post: PostRow } = $props();

    const format = $derived(formatting());
    const tones = { draft: 'neutral', scheduled: 'info', published: 'success', archived: 'warning' } as const;
</script>

<article class="flex gap-4 rounded-lg border border-border p-4" data-test="post-summary" data-post={post.id}>
    {#if post.image !== null}
        <img src={post.image.url} alt="" class="hidden size-20 shrink-0 rounded-md object-cover sm:block" loading="lazy" />
    {/if}
    <div class="min-w-0 space-y-1">
        <h3 class="text-base font-medium">
            <Link href={show(post.id)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{post.title}</Link>
        </h3>
        <p class="line-clamp-2 text-sm text-muted-foreground">{post.lead}</p>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
            <StatusBadge label={t(`posts.state.${post.state}`)} tone={tones[post.state]} />
            <span data-test="post-period">
                {#if post.end === null}
                    {t('posts.period_open', { start: boundText(post.start, format), until: formatDate(post.endsAt, format) })}
                {:else}
                    {t('posts.period', { start: boundText(post.start, format), end: boundText(post.end, format) })}
                {/if}
            </span>
            {#if post.state === 'scheduled'}
                <span data-test="post-not-yet-active">{t('posts.not_yet_active', { start: boundText(post.start, format) })}</span>
            {/if}
            <span>{post.fixedPosition === null ? t('posts.position_calculated') : t('posts.position_fixed', { position: String(post.fixedPosition) })}</span>
            {#if post.areas.length > 0}
                <span>{post.areas.join(', ')}</span>
            {/if}
        </div>
    </div>
</article>
