<script module lang="ts">
    import { index } from '@/routes/posts';

    export const layout = {
        breadcrumbs: [{ title: 'posts.title', href: index() }],
    };
</script>

<script lang="ts">
    // Writes or changes a news post (FR-PUB-001 to FR-PUB-007, FR-PUB-028, FR-PUB-043, ADR-0099 items
    // 1, 2, 7, 8 and 12): title, lead and author, an image cropped before it is saved with its source
    // credit, the publication period as dates with or without a time, a fixed home-page position and
    // the publication areas, then its content blocks in their order (FR-PUB-019 to FR-PUB-027, items
    // 9 to 11), all saved in one request. A new post is a draft; it is finished on its own page.
    import { Form, Link } from '@inertiajs/svelte';
    import PostsController from '@/actions/App/Adapters/Http/Posts/PostsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import BlockEditor from '@/components/posts/BlockEditor.svelte';
    import ImageCropper from '@/components/posts/ImageCropper.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n';
    import { entryOf, freshKey, moved } from '@/lib/posts';
    import type { BlockEntry, BlockType, StoredBlock } from '@/lib/posts';
    import { show } from '@/routes/posts';

    type Stored = {
        id: number;
        title: string;
        lead: string;
        author: string;
        start_date: string;
        start_time: string;
        end_date: string;
        end_time: string;
        fixed_position: number | null;
        areas: number[];
        image_credit: string;
        image: { width: number; height: number } | null;
        blocks: StoredBlock[];
    };

    let {
        post,
        areas,
        slots,
        limits,
        blockTypes,
        placements,
    }: {
        post: Stored | null;
        areas: { id: number; name: string; parent: number | null; active: boolean }[];
        slots: number;
        limits: { title: number; lead: number; author: number; credit: number; label: number; reference: number; rawHtml: number; blocks: number; gallery: number };
        blockTypes: BlockType[];
        placements: string[];
    } = $props();

    // The blocks as the form holds them; a block keeps its key while it moves (FR-PUB-027).
    // svelte-ignore state_referenced_locally
    let blocks = $state<BlockEntry[]>((post?.blocks ?? []).map(entryOf));
    // svelte-ignore state_referenced_locally
    let adding = $state<BlockType>(blockTypes[0] ?? 'paragraph');
    const rawHtml = $derived(blockTypes.includes('raw_html'));

    function addBlock(): void {
        blocks = [...blocks, { key: freshKey(), type: adding, stored: null, gallery: adding === 'gallery' ? [{ key: freshKey(), file: null, url: null, credit: '' }] : [] }];
    }

    let keepImage = $state(true);
    let chosen = $state(false);
    const hasImage = $derived(chosen || (post?.image !== null && post?.image !== undefined && keepImage));
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const title = $derived(post === null ? t('posts.new') : t('posts.edit'));
    const action = $derived(post === null ? PostsController.store.form() : PostsController.update.form(post.id));
</script>

<AppHead {title} />

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} {title} description={t('posts.form_description')} />

    <Form {...action} class="space-y-6" data-test="post-form">
        {#snippet children({ errors, processing })}
            <div class="grid gap-1">
                <Label for="post-title">{t('posts.field.title')}</Label>
                <Input id="post-title" name="title" value={post?.title ?? ''} maxlength={limits.title} required autocomplete="off" data-test="post-title" />
                <InputError message={errors.title} />
            </div>
            <div class="grid gap-1">
                <Label for="post-lead">{t('posts.field.lead')}</Label>
                <textarea id="post-lead" name="lead" rows="3" maxlength={limits.lead} required class="rounded-md border border-input bg-background px-3 py-2 text-sm" value={post?.lead ?? ''} data-test="post-lead"></textarea>
                <InputError message={errors.lead} />
            </div>
            <div class="grid gap-1 sm:max-w-sm">
                <Label for="post-author">{t('posts.field.author')}</Label>
                <Input id="post-author" name="author" value={post?.author ?? ''} maxlength={limits.author} autocomplete="off" aria-describedby="post-author-hint" />
                <p id="post-author-hint" class="text-sm text-muted-foreground">{t('posts.field.author_hint')}</p>
                <InputError message={errors.author} />
            </div>

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium">{t('posts.field.image')}</legend>
                {#if post?.image}
                    <input type="hidden" name="keep_image" value={keepImage ? '1' : '0'} />
                    <img src={`/posts/${post.id}/image`} alt={t('posts.crop.current')} class="max-h-48 w-auto max-w-full rounded-md" />
                    <label class="flex min-h-9 items-center gap-2 text-sm">
                        <input type="checkbox" checked={keepImage} onchange={(event) => (keepImage = event.currentTarget.checked)} class="size-4 accent-primary" data-test="post-keep-image" />
                        {t('posts.field.keep_image')}
                    </label>
                {/if}
                <Label for="post-image">{post?.image ? t('posts.field.replace_image') : t('posts.field.new_image')}</Label>
                <ImageCropper id="post-image" describedBy="post-image-hint" onchosen={(value) => (chosen = value)} />
                <p id="post-image-hint" class="text-sm text-muted-foreground">{t('posts.field.image_hint')}</p>
                <InputError message={errors.image ?? errors['crop.x'] ?? errors['crop.width']} />
                {#if hasImage}
                    <div class="grid gap-1">
                        <Label for="post-credit">{t('posts.field.credit')}</Label>
                        <Input id="post-credit" name="image_credit" value={post?.image_credit ?? ''} maxlength={limits.credit} required autocomplete="off" data-test="post-credit" />
                        <InputError message={errors.image_credit} />
                    </div>
                {:else}
                    <InputError message={errors.image_credit} />
                {/if}
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium">{t('posts.field.period')}</legend>
                <p class="text-sm text-muted-foreground" id="post-period-hint">{t('posts.field.period_hint')}</p>
                <div class="flex flex-wrap gap-4">
                    <div class="grid gap-1">
                        <Label for="post-start-date">{t('posts.field.start_date')}</Label>
                        <input id="post-start-date" type="date" name="start_date" value={post?.start_date ?? ''} required class={field} aria-describedby="post-period-hint" data-test="post-start-date" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="post-start-time">{t('posts.field.start_time')}</Label>
                        <input id="post-start-time" type="time" name="start_time" value={post?.start_time ?? ''} class={field} data-test="post-start-time" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="post-end-date">{t('posts.field.end_date')}</Label>
                        <input id="post-end-date" type="date" name="end_date" value={post?.end_date ?? ''} class={field} data-test="post-end-date" />
                    </div>
                    <div class="grid gap-1">
                        <Label for="post-end-time">{t('posts.field.end_time')}</Label>
                        <input id="post-end-time" type="time" name="end_time" value={post?.end_time ?? ''} class={field} />
                    </div>
                </div>
                <InputError message={errors.start_date ?? errors.start_time} />
                <InputError message={errors.end_date ?? errors.end_time} />
            </fieldset>

            <div class="grid gap-1 sm:max-w-sm">
                <Label for="post-position">{t('posts.field.position')}</Label>
                <select id="post-position" name="fixed_position" class={field} value={post?.fixed_position === null || post === null ? '' : String(post.fixed_position)} aria-describedby="post-position-hint" data-test="post-position">
                    <option value="">{t('posts.position_calculated')}</option>
                    {#each Array.from({ length: slots }, (_, index) => index + 1) as position (position)}
                        <option value={String(position)}>{t('posts.position_fixed', { position: String(position) })}</option>
                    {/each}
                </select>
                <p id="post-position-hint" class="text-sm text-muted-foreground">{t('posts.field.position_hint', { count: String(slots) })}</p>
                <InputError message={errors.fixed_position} />
            </div>

            <fieldset class="space-y-1">
                <legend class="text-sm font-medium">{t('posts.field.areas')}</legend>
                {#if areas.length === 0}
                    <p class="text-sm text-muted-foreground">{t('posts.field.no_areas')}</p>
                {/if}
                <div class="flex flex-wrap gap-x-6 gap-y-1">
                    {#each areas as area (area.id)}
                        <label class="flex min-h-9 items-center gap-2 text-sm">
                            <input type="checkbox" name="areas[]" value={String(area.id)} checked={post?.areas.includes(area.id) ?? false} class="size-4 accent-primary" data-test="post-area" />
                            {area.name}{area.active ? '' : ` (${t('posts.field.inactive')})`}
                        </label>
                    {/each}
                </div>
                <p class="text-sm text-muted-foreground">{t('posts.field.areas_hint')}</p>
                <InputError message={errors.areas} />
            </fieldset>

            <fieldset class="space-y-3" aria-describedby="post-blocks-hint">
                <legend class="text-sm font-medium">{t('posts.field.blocks')}</legend>
                <p id="post-blocks-hint" class="text-sm text-muted-foreground">{t('posts.field.blocks_hint')}</p>
                <input type="hidden" name="blocks_sent" value="1" />
                {#if blocks.length === 0}
                    <p class="text-sm text-muted-foreground">{t('posts.field.no_blocks')}</p>
                {/if}
                <ol class="space-y-3" data-test="post-blocks">
                    {#each blocks as entry, position (entry.key)}
                        <BlockEditor
                            {entry}
                            index={position}
                            count={blocks.length}
                            {rawHtml}
                            {placements}
                            {limits}
                            error={errors[`blocks.${position}`]}
                            onmove={(step) => (blocks = moved(blocks, position, step))}
                            onremove={() => (blocks = blocks.filter((other) => other.key !== entry.key))}
                            ongallery={(gallery) => (blocks = blocks.map((other) => (other.key === entry.key ? { ...other, gallery } : other)))}
                        />
                    {/each}
                </ol>
                <InputError message={errors.blocks} />
                {#if blocks.length < limits.blocks}
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="grid gap-1">
                            <Label for="post-block-type">{t('posts.field.block_type')}</Label>
                            <select id="post-block-type" class={field} bind:value={adding} data-test="post-block-type">
                                {#each blockTypes as type (type)}
                                    <option value={type}>{t(`posts.block.type.${type}`)}</option>
                                {/each}
                            </select>
                        </div>
                        <Button type="button" variant="outline" onclick={addBlock} data-test="post-add-block">{t('posts.field.add_block')}</Button>
                    </div>
                {/if}
            </fieldset>

            <div class="flex flex-wrap gap-2">
                <Button type="submit" disabled={processing} data-test="save-post">{t('common.save')}</Button>
                <Button variant="outline" asChild>
                    {#snippet children(props)}<Link href={post === null ? index() : show(post.id)} class={props.class}>{t('common.cancel')}</Link>{/snippet}
                </Button>
            </div>
        {/snippet}
    </Form>
</div>
