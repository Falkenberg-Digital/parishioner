<script lang="ts">
    // The choice of a free colour from a panel of square swatches, for what an administrator colours
    // (a room, a holiday). It posts the colour as `#rrggbb`, or nothing for no colour. The chosen
    // swatch is framed and ticked, and its name and code stand beside it, so a colour is never
    // conveyed by colour alone (NFR-A11Y-002). A stored colour that is not in the panel is offered
    // as one more swatch, so it is not lost.
    import { Check, X } from '@/components/ui/icon';
    import { t } from '@/lib/i18n';
    import { offered, swatches } from '@/lib/palette';
    import { cn } from '@/lib/utils';

    let {
        id,
        name,
        label,
        value = $bindable(''),
        class: className = '',
        'data-test': dataTest,
    }: {
        id: string;
        /** The field that is posted. */
        name: string;
        /** What the colour is for; names the group. */
        label: string;
        value?: string;
        class?: string;
        'data-test'?: string;
    } = $props();

    const all = swatches();
    const current = $derived(value.toLowerCase());
    const extra = $derived(current !== '' && !offered(current) ? current : null);

    function describe(hue: string | null, shade: string, neutral: string): string {
        return hue === null ? t(`colour.neutral.${neutral}`) : t('colour.name', { hue: t(`colour.hue.${hue}`), shade: t(`colour.shade.${shade}`) });
    }

    const named = $derived(all.map((swatch) => ({ ...swatch, label: swatch.value === '' ? t('colour.neutral.none') : describe(swatch.hue, swatch.row.shade, swatch.row.neutral.name) })));
    const chosen = $derived(current === '' ? null : (named.find((swatch) => swatch.value === current)?.label ?? t('colour.custom')));
</script>

<div class={cn('grid gap-2', className)} data-test={dataTest}>
    <input type="hidden" {name} value={current} />
    <div role="radiogroup" aria-label={label} {id} class="grid w-max grid-cols-9 gap-0.5 rounded-md bg-foreground p-1">
        {#each named as swatch (swatch.value + swatch.label)}
            <label class="relative size-7 cursor-pointer" title={swatch.label}>
                <input
                    type="radio"
                    name={`${name}-swatch`}
                    value={swatch.value}
                    checked={current === swatch.value}
                    onchange={() => (value = swatch.value)}
                    class="peer absolute inset-0 size-full cursor-pointer opacity-0"
                    aria-label={swatch.label}
                    data-colour={swatch.value}
                />
                <span
                    aria-hidden="true"
                    class="pointer-events-none flex size-7 items-center justify-center border border-transparent text-background peer-checked:border-background peer-checked:ring-2 peer-checked:ring-foreground peer-checked:ring-inset peer-focus-visible:outline-2 peer-focus-visible:outline-offset-1 peer-focus-visible:outline-ring"
                    style:background-color={swatch.value === '' ? undefined : swatch.value}
                    class:bg-muted={swatch.value === ''}
                >
                    {#if swatch.value === ''}
                        <X class="size-4 text-foreground" />
                    {:else if current === swatch.value}
                        <Check class="size-4 drop-shadow" />
                    {/if}
                </span>
            </label>
        {/each}
        {#if extra !== null}
            <label class="relative size-7 cursor-pointer" title={t('colour.custom')}>
                <input type="radio" name={`${name}-swatch`} value={extra} checked class="peer absolute inset-0 size-full opacity-0" aria-label={`${t('colour.custom')} ${extra}`} data-colour={extra} />
                <span aria-hidden="true" class="pointer-events-none flex size-7 items-center justify-center border border-background ring-2 ring-foreground ring-inset" style:background-color={extra}>
                    <Check class="size-4 text-background drop-shadow" />
                </span>
            </label>
        {/if}
    </div>
    {#if chosen !== null}
        <p class="flex items-center gap-2 text-sm text-muted-foreground" data-test="colour-chosen">
            <span aria-hidden="true" class="size-4 border border-border" style:background-color={current}></span>
            {chosen} <span class="font-mono text-xs">{current}</span>
        </p>
    {/if}
</div>
