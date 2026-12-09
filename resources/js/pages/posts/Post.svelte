<script module lang="ts">
    import { index } from '@/routes/posts';

    export const layout = {
        breadcrumbs: [{ title: 'posts.title', href: index() }],
    };
</script>

<script lang="ts">
    // One news post (FR-PUB-001, FR-PUB-002, FR-PUB-012, ADR-0099 items 1 to 6, 9 and 10): its content and blocks, its
    // state and period, who created and last changed it. A holder of manage news edits it, finishes
    // it or sets it back to draft, duplicates it or removes it.
    import { Form, Link } from '@inertiajs/svelte';
    import PostsController from '@/actions/App/Adapters/Http/Posts/PostsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import PostBlocks from '@/components/posts/PostBlocks.svelte';
    import PostSummary from '@/components/posts/PostSummary.svelte';
    import { Button } from '@/components/ui/button';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import type { PostRow, StoredBlock } from '@/lib/posts';
    import { show as showBooking } from '@/routes/bookings';
    import { edit } from '@/routes/posts';
    import { post as previewPost } from '@/routes/previews';

    type Detail = PostRow & {
        author: string | null;
        createdBy: string | null;
        createdAt: number;
        changedBy: string | null;
        changedAt: number;
        imageCredit: string | null;
        blocks: StoredBlock[];
        /** The booking of an event post (FR-PUB-034 criterion 2). */
        event: { booking: number; title: string; startsAt: number } | null;
        /** The last change notice to the website (FR-PUB-060 criterion 2). */
        delivery: { state: string; attemptedAt: number | null; reason: string | null } | null;
    };

    let { post, canManage }: { post: Detail; canManage: boolean } = $props();

    const format = $derived(formatting());
    let confirming = $state(false);
</script>

<AppHead title={post.title} />

<div class="space-y-6 px-4 py-6">
    <Heading level={1} title={post.title} description={post.author === null ? undefined : t('posts.by', { author: post.author })} />

    <PostSummary {post} />

    {#if post.event !== null}
        <p class="text-sm" data-test="post-event">
            {t('posts.event.booking')}
            <Link href={showBooking(post.event.booking)} class="underline underline-offset-4">{post.event.title}</Link>,
            {formatDateTime(post.event.startsAt, format)}
        </p>
    {/if}

    {#if post.delivery !== null}
        <p class="text-sm text-muted-foreground" data-test="post-delivery">
            {t(`website.state.${post.delivery.state}`)}{#if post.delivery.attemptedAt !== null}, {formatDateTime(post.delivery.attemptedAt, format)}{/if}{#if post.delivery.reason !== null}
                ({post.delivery.reason}){/if}
        </p>
    {/if}

    {#if post.image !== null}
        <figure class="space-y-1">
            <img src={post.image.url} alt="" width={post.image.width} height={post.image.height} class="h-auto max-h-96 w-auto max-w-full rounded-md" data-test="post-image" />
            <figcaption class="text-sm text-muted-foreground" data-test="post-image-credit">{post.imageCredit}</figcaption>
        </figure>
    {/if}

    <p class="max-w-prose text-base whitespace-pre-line">{post.lead}</p>

    <PostBlocks blocks={post.blocks} />

    <p class="text-sm text-muted-foreground">
        {t('posts.created', { name: post.createdBy ?? t('posts.unknown_account'), at: formatDateTime(post.createdAt, format) })}
        · {t('posts.changed', { name: post.changedBy ?? t('posts.unknown_account'), at: formatDateTime(post.changedAt, format) })}
    </p>

    {#if canManage}
        <div class="flex flex-wrap items-start gap-2">
            <Button asChild>
                {#snippet children(props)}<Link href={edit(post.id)} class={props.class} data-test="edit-post">{t('posts.edit')}</Link>{/snippet}
            </Button>
            <Button asChild variant="outline">
                {#snippet children(props)}<Link href={previewPost(post.id)} class={props.class} data-test="preview-post">{t('previews.open')}</Link>{/snippet}
            </Button>
            <Form {...PostsController.status.form(post.id)} options={{ preserveScroll: true }}>
                {#snippet children({ errors, processing })}
                    {#if post.status === 'draft'}
                        <input type="hidden" name="status" value="finished" />
                        <Button type="submit" variant="outline" disabled={processing} data-test="finish-post">{t('posts.finish')}</Button>
                    {:else if post.status === 'archived'}
                        <input type="hidden" name="status" value="finished" />
                        <Button type="submit" variant="outline" disabled={processing} data-test="finish-post">{t('posts.promote')}</Button>
                    {:else}
                        <input type="hidden" name="status" value="draft" />
                        <Button type="submit" variant="outline" disabled={processing} data-test="draft-post">{t('posts.to_draft')}</Button>
                    {/if}
                    <InputError message={errors.status} />
                {/snippet}
            </Form>
            <Form {...PostsController.duplicate.form(post.id)}>
                {#snippet children({ processing })}
                    <Button type="submit" variant="outline" disabled={processing} data-test="duplicate-post">{t('posts.duplicate')}</Button>
                {/snippet}
            </Form>
            {#if confirming}
                <Form {...PostsController.destroy.form(post.id)} class="flex flex-wrap items-center gap-2">
                    {#snippet children({ processing })}
                        <span class="text-sm">{t('posts.remove_confirm')}</span>
                        <Button type="submit" variant="destructive" disabled={processing} data-test="remove-post-confirm">{t('posts.remove')}</Button>
                        <Button type="button" variant="outline" onclick={() => (confirming = false)}>{t('common.cancel')}</Button>
                    {/snippet}
                </Form>
            {:else}
                <Button type="button" variant="destructive" onclick={() => (confirming = true)} data-test="remove-post">{t('posts.remove')}</Button>
            {/if}
        </div>
        {#if post.status === 'archived'}
            <p class="text-sm text-muted-foreground">{t('posts.promote_hint')}</p>
        {/if}
    {/if}
</div>
