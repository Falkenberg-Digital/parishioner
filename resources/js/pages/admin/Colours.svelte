<script module lang="ts">
    import { index } from '@/routes/admin/colours';

    export const layout = {
        breadcrumbs: [{ title: 'admin.colours.title', href: index() }],
    };
</script>

<script lang="ts">
    // The tenant's value colours (ADR-0088 item 5) as a list page (ADR-0066): one attribute at a time,
    // its values with their colours read-only, and one dialog that edits the colours of the attribute,
    // each value automatic or one of the eight colours with its swatch and number.
    import { Form, router } from '@inertiajs/svelte';
    import ColoursController from '@/actions/App/Adapters/Http/Administration/ColoursController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { Label } from '@/components/ui/label';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { t } from '@/lib/i18n';

    type Value = { value: number | string; label: string; token: number; assigned: number | null };

    let {
        attributes,
        attribute,
        values,
        tokens,
    }: {
        attributes: { name: string; label: string }[];
        attribute: string;
        values: Value[];
        tokens: number;
    } = $props();

    let editing = $state(false);
    // The colour chosen for each value in the dialog; 0 is automatic.
    let chosen = $state<Record<string, string>>({});
    const colours = $derived(Array.from({ length: tokens }, (_, index) => index + 1));
    const label = $derived(attributes.find((entry) => entry.name === attribute)?.label ?? attribute);
    const field = 'h-9 rounded-md border border-input bg-background px-2 text-sm';

    function open(): void {
        chosen = Object.fromEntries(values.map((value) => [String(value.value), String(value.assigned ?? 0)]));
        editing = true;
    }

    function swatch(value: Value): number {
        const picked = Number(chosen[String(value.value)] ?? 0);

        return picked === 0 ? value.token : picked;
    }
</script>

<AppHead title={t('admin.colours.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading level={1} title={t('admin.colours.title')} description={t('admin.colours.description')} />

    <div class="grid max-w-sm gap-1">
        <Label for="colours-attribute">{t('admin.colours.attribute')}</Label>
        <select
            id="colours-attribute"
            class={field}
            value={attribute}
            onchange={(event) => router.visit(ColoursController.index.url({ query: { attribute: event.currentTarget.value } }))}
            data-test="colours-attribute"
        >
            {#each attributes as entry (entry.name)}
                <option value={entry.name}>{entry.label}</option>
            {/each}
        </select>
    </div>

    <section class="space-y-3" aria-labelledby="values-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="values-heading" class="text-base font-medium">{label}</h2>
            {#if values.length > 0}
                <Button type="button" onclick={open} data-test="edit-colours">{t('admin.colours.edit')}</Button>
            {/if}
        </div>
        {#if values.length === 0}
            <p class="text-sm text-muted-foreground" data-test="colours-empty">{t('admin.colours.empty')}</p>
        {:else}
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each values as value (value.value)}
                    <li class="flex flex-wrap items-center justify-between gap-3 px-3 py-2" data-test="colour-value" data-value={value.value}>
                        <ValueMarker class="text-sm" label={value.label} token={value.token} />
                        <span class="text-sm text-muted-foreground" data-test="colour-state">
                            {value.assigned === null ? t('admin.colours.automatic_now', { token: value.token }) : t('admin.colours.colour', { token: value.token })}
                        </span>
                    </li>
                {/each}
            </ul>
        {/if}
    </section>
</div>

<Dialog open={editing} onOpenChange={(open: boolean) => !open && (editing = false)}>
    <DialogContent class="max-w-xl">
        {#if editing}
            <DialogTitle>{t('admin.colours.edit_of', { attribute: label })}</DialogTitle>
            <Form {...ColoursController.update.form()} class="grid gap-4" options={{ preserveScroll: true }} onSuccess={() => (editing = false)}>
                {#snippet children({ errors, processing })}
                    <input type="hidden" name="attribute" value={attribute} />
                    <div class="grid gap-3">
                        {#each values as value, index (value.value)}
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <Label for={`colour-${index}`} class="min-w-0 flex-1">
                                    <ValueMarker class="text-sm" label={value.label} token={swatch(value)} />
                                </Label>
                                <select id={`colour-${index}`} name={`tokens[${value.value}]`} class={field} bind:value={chosen[String(value.value)]} data-test="colour-choice">
                                    <option value="0">{t('admin.colours.automatic')}</option>
                                    {#each colours as colour (colour)}
                                        <option value={String(colour)}>{t('admin.colours.colour', { token: colour })}</option>
                                    {/each}
                                </select>
                            </div>
                        {/each}
                    </div>
                    <InputError message={errors.tokens} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onclick={() => (editing = false)}>{t('common.cancel')}</Button>
                        <Button type="submit" disabled={processing} data-test="save-colours">{t('common.save')}</Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {/if}
    </DialogContent>
</Dialog>
