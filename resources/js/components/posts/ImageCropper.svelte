<script lang="ts">
    // An image chosen for a post and the region of it to keep (FR-PUB-003, ADR-0099 item 8). The
    // region is dragged on the picture or typed as percentages; both stay in step. Only the region
    // is sent with the file, and the server crops it.
    import { onDestroy } from 'svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n';
    import { croppedSize, regionBetween, regionFromPercent, WHOLE } from '@/lib/posts';
    import type { Region } from '@/lib/posts';

    let {
        id,
        name = 'image',
        crop = 'crop',
        describedBy,
        onchosen,
    }: {
        id: string;
        name?: string;
        crop?: string;
        describedBy?: string;
        onchosen?: (chosen: boolean) => void;
    } = $props();

    let url = $state<string | null>(null);
    let natural = $state({ width: 0, height: 0 });
    let region = $state<Region>({ ...WHOLE });
    let start: { x: number; y: number } | null = null;
    let frame = $state<HTMLDivElement | null>(null);

    const percent = (value: number): number => Math.round(value * 1000) / 10;
    const kept = $derived(croppedSize(region, natural.width, natural.height));

    function choose(event: Event): void {
        const file = (event.currentTarget as HTMLInputElement).files?.[0] ?? null;
        if (url !== null) {
            URL.revokeObjectURL(url);
        }
        url = file === null ? null : URL.createObjectURL(file);
        region = { ...WHOLE };
        onchosen?.(file !== null);
    }

    function point(event: PointerEvent): { x: number; y: number } {
        const box = frame?.getBoundingClientRect();
        if (box === undefined || box.width === 0 || box.height === 0) {
            return { x: 0, y: 0 };
        }

        return { x: (event.clientX - box.left) / box.width, y: (event.clientY - box.top) / box.height };
    }

    function down(event: PointerEvent): void {
        start = point(event);
        (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
    }

    function move(event: PointerEvent): void {
        if (start !== null) {
            region = regionBetween(start, point(event));
        }
    }

    function up(event: PointerEvent): void {
        if (start !== null) {
            region = regionBetween(start, point(event));
            start = null;
        }
    }

    function typed(field: keyof Region, value: string): void {
        const values = { x: percent(region.x), y: percent(region.y), width: percent(region.width), height: percent(region.height), [field]: Number(value) };
        region = regionFromPercent(values.x, values.y, values.width, values.height);
    }

    onDestroy(() => {
        if (url !== null) {
            URL.revokeObjectURL(url);
        }
    });
</script>

<div class="space-y-3">
    <input {id} type="file" {name} accept="image/jpeg,image/png,image/webp" aria-describedby={describedBy} class="min-h-9 text-sm" onchange={choose} data-test="post-image-file" />

    {#if url !== null}
        <input type="hidden" name={`${crop}[x]`} value={region.x} />
        <input type="hidden" name={`${crop}[y]`} value={region.y} />
        <input type="hidden" name={`${crop}[width]`} value={region.width} />
        <input type="hidden" name={`${crop}[height]`} value={region.height} />

        <p class="text-sm text-muted-foreground" id={`${id}-crop-hint`}>{t('posts.crop.hint')}</p>
        <div
            bind:this={frame}
            class="relative inline-block max-w-full touch-none select-none"
            role="presentation"
            onpointerdown={down}
            onpointermove={move}
            onpointerup={up}
        >
            <img
                src={url}
                alt={t('posts.crop.preview')}
                class="block max-h-96 max-w-full"
                draggable="false"
                onload={(event) => {
                    const image = event.currentTarget as HTMLImageElement;
                    natural = { width: image.naturalWidth, height: image.naturalHeight };
                }}
            />
            <div
                class="pointer-events-none absolute border-2 border-primary shadow-[0_0_0_9999px_rgb(0_0_0/0.45)]"
                style:left={`${region.x * 100}%`}
                style:top={`${region.y * 100}%`}
                style:width={`${region.width * 100}%`}
                style:height={`${region.height * 100}%`}
                data-test="post-image-region"
            ></div>
        </div>

        <fieldset class="grid max-w-xl grid-cols-2 gap-3 sm:grid-cols-4" aria-describedby={`${id}-crop-hint`}>
            <legend class="mb-1 text-sm font-medium">{t('posts.crop.region')}</legend>
            {#each [['x', 'posts.crop.left'], ['y', 'posts.crop.top'], ['width', 'posts.crop.width'], ['height', 'posts.crop.height']] as [field, label] (field)}
                <div class="grid gap-1">
                    <Label for={`${id}-${field}`}>{t(label)}</Label>
                    <Input
                        id={`${id}-${field}`}
                        type="number"
                        min="0"
                        max="100"
                        step="0.1"
                        value={percent(region[field as keyof Region])}
                        onchange={(event) => typed(field as keyof Region, (event.currentTarget as HTMLInputElement).value)}
                        data-test={`post-image-${field}`}
                    />
                </div>
            {/each}
        </fieldset>
        <div class="flex flex-wrap items-center gap-3">
            <Button type="button" variant="outline" onclick={() => (region = { ...WHOLE })} data-test="post-image-whole">{t('posts.crop.whole')}</Button>
            {#if natural.width > 0}
                <span class="text-sm text-muted-foreground" aria-live="polite">{t('posts.crop.kept', { width: String(kept.width), height: String(kept.height) })}</span>
            {/if}
        </div>
    {/if}
</div>
