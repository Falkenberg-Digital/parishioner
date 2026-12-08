<script lang="ts">
    // The content blocks of a post in their order, as the staff read them (FR-PUB-019 to FR-PUB-027).
    // A paragraph shows the rich text the server sanitised; a raw HTML block is shown only in a frame
    // without scripts or access to the application (ADR-0099 item 10). A video and a map are links
    // to their service: the staff interface loads nothing from another site.
    import { t } from '@/lib/i18n';
    import { videoAddress } from '@/lib/posts';
    import type { StoredBlock } from '@/lib/posts';

    let { blocks }: { blocks: StoredBlock[] } = $props();

    const kilobytes = (bytes: number): string => String(Math.max(1, Math.round(bytes / 1024)));
    const mapAddress = (map: { latitude: number; longitude: number }): string =>
        `https://map.geo.admin.ch/?swisssearch=${encodeURIComponent(`${map.latitude},${map.longitude}`)}`;
</script>

<div class="max-w-prose space-y-4" data-test="post-blocks">
    {#each blocks as block (block.id)}
        {#if block.type === 'paragraph' && block.html}
            <div class="prose-post space-y-2 text-base" data-test="block-paragraph">
                <!-- eslint-disable-next-line svelte/no-at-html-tags -- sanitised on the server to headings, emphasis, lists and links (ADR-0099 item 10) -->
                {@html block.html}
            </div>
        {:else if block.type === 'image' && block.file}
            <figure class={block.placement === 'inline' ? 'space-y-1 sm:max-w-xs' : 'space-y-1'}>
                <img src={block.file.url} alt="" width={block.file.width} height={block.file.height} class="h-auto w-full rounded-md" />
                <figcaption class="text-sm text-muted-foreground">{block.credit}</figcaption>
            </figure>
        {:else if block.type === 'file' && block.file}
            <p>
                <a href={block.file.url} class="underline underline-offset-4" data-test="block-file-link">{block.label ?? block.file.name}</a>
                <span class="text-sm text-muted-foreground">({t('posts.block.kilobytes', { size: kilobytes(block.file.bytes) })})</span>
            </p>
        {:else if block.type === 'video' && block.video}
            <p><a href={videoAddress(block.video)} rel="noopener noreferrer" target="_blank" class="underline underline-offset-4" data-test="block-video-link">{t(`posts.block.video_on_${block.video.platform}`)}</a></p>
        {:else if block.type === 'map' && block.map}
            <p>
                <a href={mapAddress(block.map)} rel="noopener noreferrer" target="_blank" class="underline underline-offset-4" data-test="block-map-link">{block.map.address}</a>
            </p>
        {:else if block.type === 'gallery'}
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {#each block.gallery as image (image.file)}
                    <li>
                        <figure class="space-y-1">
                            <img src={image.url} alt="" width={image.width} height={image.height} class="aspect-square h-auto w-full rounded-md object-cover" />
                            <figcaption class="text-xs text-muted-foreground">{image.credit}</figcaption>
                        </figure>
                    </li>
                {/each}
            </ul>
        {:else if block.type === 'raw_html' && block.html}
            <iframe title={t('posts.block.html_preview')} sandbox="" srcdoc={block.html} class="h-64 w-full rounded-md border" data-test="block-raw-html"></iframe>
        {/if}
    {/each}
</div>
