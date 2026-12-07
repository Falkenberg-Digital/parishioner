<script lang="ts">
    // The one dialog a traffic light is created and edited in (FR-LST-038, ADR-0083 item 11): its
    // conditions, the setting to hide it at zero hits and, for an existing light, the way to remove it.
    import InputError from '@/components/InputError.svelte';
    import TrafficLightMarker from '@/components/lists/TrafficLightMarker.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { X } from '@/components/ui/icon';
    import { StatusSwatches } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { t } from '@/lib/i18n';
    import { LIGHT_COLOURS, lightAt, nextBoundary } from '@/lib/lights';
    import type { LightCondition, LightLimits, ListLight } from '@/lib/lights';

    let {
        open = $bindable(false),
        name,
        light,
        defaults,
        limits,
        errors = {},
        onsave,
        onremove,
        onOpenChange,
    }: {
        open?: boolean;
        /** Told when the dialog opens or closes, for a page that keeps the state itself. */
        onOpenChange?: (open: boolean) => void;
        /** The name of the list the light stands on. */
        name: string;
        /** The reader's light on the list; null while they have none. */
        light: ListLight | null;
        /** The conditions a new light is proposed with (FR-LST-073). */
        defaults: LightCondition[];
        limits: LightLimits;
        /** What the server refused, under `conditions` and `conditions.N`. */
        errors?: Record<string, string | undefined>;
        onsave: (light: { conditions: LightCondition[]; hide_at_zero: boolean }) => void;
        onremove: () => void;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
    const columns = 'grid grid-cols-[6rem_auto_minmax(0,1fr)_2.25rem] items-center gap-3';
    const swatches = LIGHT_COLOURS.map((colour) => ({
        value: colour,
        label: t(`lists.light.colour.${colour}`),
        tone: ({ green: 'success', amber: 'warning', red: 'danger', hidden: null } as const)[colour],
    }));

    let conditions = $state<LightCondition[]>([]);
    let hideAtZero = $state(false);
    let previewCount = $state(1);
    let wasOpen = false;
    const previewed = $derived(lightAt(conditions, Number(previewCount)));

    $effect(() => {
        // The draft starts from the light, or from the defaults, each time the dialog opens.
        if (open && !wasOpen) {
            conditions = (light?.conditions ?? defaults).map((condition) => ({ ...condition }));
            hideAtZero = light?.hideAtZero ?? false;
        }
        wasOpen = open;
    });

    function show(value: boolean) {
        open = value;
        onOpenChange?.(value);
    }

    function add() {
        conditions = [...conditions, { from: nextBoundary(conditions), colour: 'hidden', label: '' }];
    }
</script>

<Dialog {open} onOpenChange={show}>
    <DialogContent class="max-w-2xl">
        <DialogTitle>{t('lists.light.title', { name })}</DialogTitle>
        <DialogDescription>{t('lists.light.description')}</DialogDescription>
        <form
            class="space-y-4"
            onsubmit={(event) => {
                event.preventDefault();
                onsave({ conditions: conditions.map((condition) => ({ ...condition })), hide_at_zero: hideAtZero });
            }}
            data-test="light-form"
        >
            <div>
                <div class="{columns} pb-1 text-xs text-muted-foreground" aria-hidden="true">
                    <span>{t('lists.light.from')}</span>
                    <span>{t('lists.light.colour')}</span>
                    <span>{t('lists.light.label')}</span>
                    <span></span>
                </div>
                <ol class="max-h-72 overflow-y-auto">
                    {#each conditions as condition, position (position)}
                        <li class="border-t border-border py-1.5" data-test="light-condition">
                            <fieldset class={columns}>
                                <legend class="sr-only">{t('lists.light.condition', { number: position + 1 })}</legend>
                                <input
                                    type="number"
                                    class="{field} w-24"
                                    min="0"
                                    max={limits.boundary}
                                    step="1"
                                    required
                                    aria-label={t('lists.light.from')}
                                    bind:value={condition.from}
                                    data-test="light-from"
                                />
                                <StatusSwatches
                                    name={`light-colour-${position}`}
                                    label={t('lists.light.colour')}
                                    bind:value={condition.colour}
                                    options={swatches}
                                    data-test="light-colour"
                                />
                                <input
                                    type="text"
                                    class={field}
                                    maxlength={limits.label}
                                    required
                                    aria-label={t('lists.light.label')}
                                    bind:value={condition.label}
                                    data-test="light-label"
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    disabled={conditions.length === 1}
                                    aria-label={t('lists.light.remove', { number: position + 1 })}
                                    onclick={() => (conditions = conditions.filter((_, index) => index !== position))}
                                    data-test="light-remove-condition"
                                >
                                    <X class="size-4" aria-hidden="true" />
                                </Button>
                            </fieldset>
                            <InputError message={errors[`conditions.${position}`]} />
                        </li>
                    {/each}
                </ol>
            </div>
            <Button type="button" variant="outline" size="sm" disabled={conditions.length >= limits.conditions} onclick={add} data-test="light-add-condition">
                {t('lists.light.add')}
            </Button>
            <InputError message={errors.conditions} />
            <div class="flex flex-wrap items-center gap-3 rounded-lg border border-border bg-muted/40 px-3 py-2 text-sm" data-test="light-preview">
                <span class="text-muted-foreground">{t('lists.light.preview')}</span>
                {#if previewed !== null}
                    <TrafficLightMarker state={previewed} />
                {/if}
                <label class="ml-auto flex items-center gap-2 text-muted-foreground">
                    {t('lists.light.preview_count')}
                    <input type="number" class="{field} h-8 w-20" min="0" step="1" bind:value={previewCount} data-test="light-preview-count" />
                </label>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <Switch bind:checked={hideAtZero} data-test="light-hide-at-zero" />
                {t('lists.light.hide_at_zero')}
            </label>
            <DialogFooter>
                {#if light !== null}
                    <Button type="button" variant="ghost" class="text-destructive-foreground sm:mr-auto" onclick={onremove} data-test="light-delete">
                        {t('lists.light.delete')}
                    </Button>
                {/if}
                <Button type="button" variant="outline" onclick={() => show(false)}>{t('common.cancel')}</Button>
                <Button type="submit" data-test="light-save">{t('lists.light.save')}</Button>
            </DialogFooter>
        </form>
    </DialogContent>
</Dialog>
