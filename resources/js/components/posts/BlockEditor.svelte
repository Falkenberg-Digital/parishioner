<script lang="ts">
    // One content block in the post form (FR-PUB-019 to FR-PUB-027, ADR-0099 items 9 to 11): the
    // fields of its type under `blocks[index]`, and buttons that move it up or down or remove it.
    // Nothing is dragged. A stored block sends its id, so its files and its creator stay; a stored
    // raw HTML block is shown, not edited, to an account that may not write raw HTML.
    import ImageCropper from '@/components/posts/ImageCropper.svelte';
    import InputError from '@/components/InputError.svelte';
    import RichTextEditor from '@/components/posts/RichTextEditor.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n';
    import { freshKey, moved } from '@/lib/posts';
    import type { BlockEntry, GalleryEntry } from '@/lib/posts';

    let {
        entry,
        index,
        count,
        rawHtml,
        placements,
        limits,
        error,
        onmove,
        onremove,
        ongallery,
    }: {
        entry: BlockEntry;
        index: number;
        count: number;
        rawHtml: boolean;
        placements: string[];
        limits: { credit: number; label: number; reference: number; rawHtml: number; gallery: number };
        error?: string;
        onmove: (step: -1 | 1) => void;
        onremove: () => void;
        ongallery: (gallery: GalleryEntry[]) => void;
    } = $props();

    const base = $derived(`blocks[${index}]`);
    const id = $derived(`block-${entry.key}`);
    const stored = $derived(entry.stored);
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const area = 'rounded-md border border-input bg-background px-3 py-2 text-sm';
    const locked = $derived(entry.type === 'raw_html' && !rawHtml);
    const position = $derived(String(index + 1));
</script>

<li class="space-y-3 rounded-md border p-3" data-test="post-block" data-type={entry.type}>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-medium" id={`${id}-title`}>{t('posts.block.heading', { position, type: t(`posts.block.type.${entry.type}`) })}</h3>
        <div class="flex flex-wrap gap-1">
            <Button type="button" size="sm" variant="outline" disabled={index === 0} onclick={() => onmove(-1)} aria-label={t('posts.block.up', { position })} data-test="block-up">{t('posts.block.up_short')}</Button>
            <Button type="button" size="sm" variant="outline" disabled={index === count - 1} onclick={() => onmove(1)} aria-label={t('posts.block.down', { position })} data-test="block-down">{t('posts.block.down_short')}</Button>
            {#if !locked}
                <Button type="button" size="sm" variant="outline" onclick={onremove} aria-label={t('posts.block.remove', { position })} data-test="block-remove">{t('posts.block.remove_short')}</Button>
            {/if}
        </div>
    </div>

    <input type="hidden" name={`${base}[type]`} value={entry.type} />
    {#if stored !== null}
        <input type="hidden" name={`${base}[id]`} value={stored.id} />
    {/if}

    {#if entry.type === 'paragraph'}
        <span class="sr-only" id={`${id}-label`}>{t('posts.block.text')}</span>
        <RichTextEditor id={`${id}-text`} name={`${base}[text]`} value={stored?.html ?? ''} labelledBy={`${id}-label`} />
    {:else if entry.type === 'raw_html'}
        {#if locked}
            <p class="text-sm text-muted-foreground">{t('posts.block.raw_locked')}</p>
        {:else}
            <Label for={`${id}-html`}>{t('posts.block.html')}</Label>
            <textarea id={`${id}-html`} name={`${base}[text]`} rows="8" maxlength={limits.rawHtml} class={`${area} w-full font-mono`} aria-describedby={`${id}-html-hint`} data-test="block-html">{stored?.html ?? ''}</textarea>
            <p id={`${id}-html-hint`} class="text-sm text-muted-foreground">{t('posts.block.html_hint')}</p>
        {/if}
        {#if stored?.html}
            <iframe title={t('posts.block.html_preview')} sandbox="" srcdoc={stored.html} class="h-48 w-full rounded-md border"></iframe>
        {/if}
    {:else if entry.type === 'image'}
        {#if stored?.file}
            <img src={stored.file.url} alt={t('posts.crop.current')} class="max-h-48 w-auto max-w-full rounded-md" />
        {/if}
        <Label for={`${id}-image`}>{stored?.file ? t('posts.field.replace_image') : t('posts.field.new_image')}</Label>
        <ImageCropper id={`${id}-image`} name={`${base}[image]`} crop={`${base}[crop]`} />
        <div class="flex flex-wrap gap-4">
            <div class="grid flex-1 gap-1">
                <Label for={`${id}-credit`}>{t('posts.field.credit')}</Label>
                <Input id={`${id}-credit`} name={`${base}[credit]`} value={stored?.credit ?? ''} maxlength={limits.credit} required autocomplete="off" data-test="block-credit" />
            </div>
            <div class="grid gap-1">
                <Label for={`${id}-placement`}>{t('posts.block.placement')}</Label>
                <select id={`${id}-placement`} name={`${base}[placement]`} class={field} value={stored?.placement ?? 'large'}>
                    {#each placements as placement (placement)}
                        <option value={placement}>{t(`posts.block.placement_${placement}`)}</option>
                    {/each}
                </select>
            </div>
        </div>
    {:else if entry.type === 'file'}
        {#if stored?.file}
            <p class="text-sm"><a href={stored.file.url} class="underline underline-offset-4">{stored.file.name}</a></p>
        {/if}
        <Label for={`${id}-file`}>{stored?.file ? t('posts.block.replace_file') : t('posts.block.new_file')}</Label>
        <input id={`${id}-file`} type="file" name={`${base}[file]`} class="min-h-9 text-sm" aria-describedby={`${id}-file-hint`} data-test="block-file" />
        <p id={`${id}-file-hint`} class="text-sm text-muted-foreground">{t('posts.block.file_hint')}</p>
        <div class="grid gap-1 sm:max-w-md">
            <Label for={`${id}-label`}>{t('posts.block.label')}</Label>
            <Input id={`${id}-label`} name={`${base}[label]`} value={stored?.label ?? ''} maxlength={limits.label} autocomplete="off" aria-describedby={`${id}-label-hint`} />
            <p id={`${id}-label-hint`} class="text-sm text-muted-foreground">{t('posts.block.label_hint')}</p>
        </div>
    {:else if entry.type === 'video'}
        <div class="grid gap-1">
            <Label for={`${id}-video`}>{t('posts.block.video')}</Label>
            <Input id={`${id}-video`} name={`${base}[text]`} value={stored?.text ?? ''} maxlength={limits.reference} required autocomplete="off" aria-describedby={`${id}-video-hint`} data-test="block-video" />
            <p id={`${id}-video-hint`} class="text-sm text-muted-foreground">{t('posts.block.video_hint')}</p>
        </div>
    {:else if entry.type === 'map'}
        <div class="grid gap-1">
            <Label for={`${id}-map`}>{t('posts.block.address')}</Label>
            <Input id={`${id}-map`} name={`${base}[text]`} value={stored?.text ?? ''} maxlength={limits.reference} required autocomplete="off" aria-describedby={`${id}-map-hint`} data-test="block-map" />
            <p id={`${id}-map-hint`} class="text-sm text-muted-foreground">{stored?.map ? t('posts.block.address_found', { address: stored.map.address }) : t('posts.block.address_hint')}</p>
        </div>
    {:else if entry.type === 'gallery'}
        <ol class="space-y-3">
            {#each entry.gallery as image, position (image.key)}
                {@const name = `${base}[gallery][${position}]`}
                {@const number = String(position + 1)}
                <li class="space-y-2 rounded-md bg-muted/40 p-2" data-test="gallery-image">
                    {#if image.file !== null}
                        <input type="hidden" name={`${name}[file]`} value={image.file} />
                        <img src={image.url} alt={t('posts.block.gallery_image', { position: number })} class="max-h-32 w-auto max-w-full rounded-md" />
                    {:else}
                        <Label for={`${id}-gallery-${image.key}`}>{t('posts.block.gallery_image', { position: number })}</Label>
                        <ImageCropper id={`${id}-gallery-${image.key}`} name={`${name}[image]`} crop={`${name}[crop]`} />
                    {/if}
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="grid flex-1 gap-1">
                            <Label for={`${id}-gallery-credit-${image.key}`}>{t('posts.field.credit')}</Label>
                            <Input id={`${id}-gallery-credit-${image.key}`} name={`${name}[credit]`} value={image.credit} maxlength={limits.credit} required autocomplete="off" data-test="gallery-credit" />
                        </div>
                        <Button type="button" size="sm" variant="outline" disabled={position === 0} onclick={() => ongallery(moved(entry.gallery, position, -1))} aria-label={t('posts.block.gallery_up', { position: number })}>{t('posts.block.up_short')}</Button>
                        <Button type="button" size="sm" variant="outline" disabled={position === entry.gallery.length - 1} onclick={() => ongallery(moved(entry.gallery, position, 1))} aria-label={t('posts.block.gallery_down', { position: number })}>{t('posts.block.down_short')}</Button>
                        <Button type="button" size="sm" variant="outline" onclick={() => ongallery(entry.gallery.filter((other) => other.key !== image.key))} aria-label={t('posts.block.gallery_remove', { position: number })} data-test="gallery-remove">{t('posts.block.remove_short')}</Button>
                    </div>
                </li>
            {/each}
        </ol>
        {#if entry.gallery.length < limits.gallery}
            <Button type="button" size="sm" variant="outline" onclick={() => ongallery([...entry.gallery, { key: freshKey(), file: null, url: null, credit: '' }])} data-test="gallery-add">{t('posts.block.gallery_add')}</Button>
        {/if}
    {/if}

    <InputError message={error} />
</li>
