<script module lang="ts">
    import { index } from '@/routes/posts';

    export const layout = {
        breadcrumbs: [{ title: 'posts.title', href: index() }],
    };
</script>

<script lang="ts">
    // The editorial views of the news posts (FR-PUB-015, ADR-0099 item 6): the home-page preview with
    // its slots and the post overview (FR-PUB-032, FR-PUB-033), the posts published now, the
    // finished posts, the drafts and the archive. Every signed-in account reads them.
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import PostSummary from '@/components/posts/PostSummary.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';
    import type { PostRow } from '@/lib/posts';
    import { create } from '@/routes/posts';

    let {
        view,
        views,
        posts,
        home,
        canManage,
    }: {
        view: string;
        views: string[];
        posts: PostRow[];
        home: { count: number; slots: { slot: number; post: PostRow | null }[]; overview: PostRow[] } | null;
        canManage: boolean;
    } = $props();
</script>

<AppHead title={t('posts.title')} />

<div class="space-y-6 px-4 py-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <Heading level={1} title={t('posts.title')} description={t('posts.description')} />
        {#if canManage}
            <Button asChild>
                {#snippet children(props)}<Link href={create()} class={props.class} data-test="new-post">{t('posts.new')}</Link>{/snippet}
            </Button>
        {/if}
    </div>

    <nav aria-label={t('posts.views')}>
        <ul class="flex flex-wrap gap-2">
            {#each views as entry (entry)}
                <li>
                    <Link
                        href={index({ query: entry === 'home' ? {} : { view: entry } })}
                        class={`inline-flex min-h-9 items-center rounded-md border px-3 text-sm ${entry === view ? 'border-primary bg-primary text-primary-foreground' : 'border-border hover:bg-accent'}`}
                        aria-current={entry === view ? 'page' : undefined}
                        data-test={`posts-view-${entry}`}>{t(`posts.view.${entry}`)}</Link
                    >
                </li>
            {/each}
        </ul>
    </nav>

    {#if home !== null}
        <section class="space-y-3" aria-labelledby="home-slots">
            <h2 id="home-slots" class="text-lg font-medium">{t('posts.home.slots', { count: String(home.count) })}</h2>
            <ol class="space-y-3" data-test="home-slots">
                {#each home.slots as entry (entry.slot)}
                    <li class="flex gap-3" data-test="home-slot" data-slot={entry.slot}>
                        <span class="w-8 shrink-0 pt-4 text-right text-sm font-medium" aria-hidden="true">{entry.slot}</span>
                        <div class="min-w-0 flex-1">
                            <span class="sr-only">{t('posts.home.slot', { slot: String(entry.slot) })}</span>
                            {#if entry.post === null}
                                <p class="rounded-lg border border-dashed border-border p-4 text-sm text-muted-foreground">{t('posts.home.empty')}</p>
                            {:else}
                                <PostSummary post={entry.post} />
                            {/if}
                        </div>
                    </li>
                {/each}
            </ol>
        </section>
        <section class="space-y-3" aria-labelledby="home-overview">
            <h2 id="home-overview" class="text-lg font-medium">{t('posts.home.overview')}</h2>
            {#if home.overview.length === 0}
                <p class="text-sm text-muted-foreground">{t('posts.home.overview_empty')}</p>
            {:else}
                <ul class="space-y-3" data-test="home-overview">
                    {#each home.overview as post (post.id)}
                        <li><PostSummary {post} /></li>
                    {/each}
                </ul>
            {/if}
        </section>
    {:else if posts.length === 0}
        <p class="text-sm text-muted-foreground" data-test="posts-empty">{t('posts.empty')}</p>
    {:else}
        <ul class="space-y-3" data-test="posts">
            {#each posts as post (post.id)}
                <li><PostSummary {post} /></li>
            {/each}
        </ul>
    {/if}
</div>
