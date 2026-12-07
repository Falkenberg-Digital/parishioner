<script module lang="ts">
    import { index } from '@/routes/admin/criteria';

    export const layout = {
        breadcrumbs: [{ title: 'criteria.title', href: index() }],
    };
</script>

<script lang="ts">
    // The tenant's criteria catalog (ADR-0076) as a list page (ADR-0066, ADR-0068): read-only rows by
    // section, one dialog to label an entry and to narrow its operators and booking kinds, and the
    // deactivated entries behind a switch.
    import { Form, page, router } from '@inertiajs/svelte';
    import CriteriaController from '@/actions/App/Adapters/Http/Administration/CriteriaController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import TranslationFields from '@/components/translations/TranslationFields.svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { t } from '@/lib/i18n';
    import { visible as shown } from '@/lib/ordering';
    import type { Translations } from '@/lib/translations';
    import { translated } from '@/lib/translations';

    type Criterion = {
        id: number;
        name: string;
        label: string;
        shipped: string;
        translations: Translations;
        section: string;
        type: string;
        operators: string[];
        allOperators: string[];
        kinds: string[];
        shippedKinds: string[];
        active: boolean;
    };

    let {
        criteria,
        sections,
        limits,
        locales,
    }: {
        criteria: Criterion[];
        sections: string[];
        limits: { label: number };
        locales: string[];
    } = $props();

    // One entry at a time (ADR-0066).
    let editing = $state<Criterion | null>(null);

    // Deactivated entries are hidden unless asked for, and come last in their section (ADR-0068).
    let showOff = $state(false);
    const deactivated = $derived(
        criteria.filter((entry) => !entry.active).length,
    );
    const bySection = $derived(
        sections
            .map((section) => ({
                section,
                entries: shown(
                    criteria.filter((entry) => entry.section === section),
                    showOff,
                ),
            }))
            .filter((group) => group.entries.length > 0),
    );

    function setActive(entry: Criterion): void {
        const form = CriteriaController.activate.form(entry.id);
        router.put(
            form.action,
            { active: entry.active ? '0' : '1' },
            { preserveScroll: true, onSuccess: () => (editing = null) },
        );
    }
</script>

<AppHead title={t('criteria.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <Heading
            level={1}
            title={t('criteria.title')}
            description={t('criteria.description')}
        />
        {#if deactivated > 0 || showOff}
            <label class="flex items-center gap-2 text-sm">
                {t('resources.show_deactivated', {
                    count: String(deactivated),
                })}
                <Switch bind:checked={showOff} data-test="show-deactivated" />
            </label>
        {/if}
    </div>

    {#each bySection as group (group.section)}
        <section
            class="space-y-3"
            aria-labelledby={`section-${group.section}`}
            data-test="criteria-section"
        >
            <h2 id={`section-${group.section}`} class="text-base font-medium">
                {t(`criteria.section.${group.section}`)}
            </h2>
            <ul class="divide-y divide-border rounded-lg border border-border">
                {#each group.entries as entry (entry.id)}
                    <li
                        class="flex flex-wrap items-center justify-between gap-3 px-3 py-3"
                        data-test="criterion"
                    >
                        <div class="min-w-0">
                            <p class="font-medium">{entry.label}</p>
                            <p class="text-sm text-muted-foreground">
                                {t(`criteria.type.${entry.type}`)} · {entry.kinds
                                    .map((kind) => t(`bookings.kind.${kind}`))
                                    .join(', ')}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            {#if !entry.active}
                                <StatusBadge
                                    label={t('catalogs.deactivated')}
                                    tone="neutral"
                                />
                            {/if}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onclick={() => (editing = entry)}
                                data-test="edit-criterion"
                            >
                                {t('common.edit')}<span class="sr-only">
                                    {entry.label}</span
                                >
                            </Button>
                        </div>
                    </li>
                {/each}
            </ul>
        </section>
    {/each}
    <InputError
        message={(page.props.errors as Record<string, string> | undefined)
            ?.active}
    />
</div>

<Dialog
    open={editing !== null}
    onOpenChange={(value: boolean) => !value && (editing = null)}
>
    <DialogContent class="max-w-xl">
        {#if editing}
            {@const entry = editing}
            <DialogTitle>{entry.label}</DialogTitle>
            <Form
                {...CriteriaController.update.form(entry.id)}
                class="grid gap-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <p class="text-sm text-muted-foreground">
                        {t('criteria.type')}: {t(`criteria.type.${entry.type}`)}
                        {#if entry.label !== entry.shipped}
                            · {t('criteria.shipped_name', {
                                name: entry.shipped,
                            })}
                        {/if}
                    </p>
                    <TranslationFields
                        id="criterion-labels"
                        {locales}
                        translations={entry.translations}
                        original={entry.shipped}
                        maxlength={limits.label}
                        summary={t('criteria.labels_summary', {
                            count: String(
                                translated(entry.translations, locales),
                            ),
                        })}
                        hint={t('criteria.labels_hint')}
                        {errors}
                    />
                    <fieldset class="grid gap-2">
                        <legend class="text-sm font-medium">
                            {t('criteria.operators')}
                        </legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            {#each entry.allOperators as operator (operator)}
                                <label class="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="operators[]"
                                        value={operator}
                                        checked={entry.operators.includes(
                                            operator,
                                        )}
                                    />
                                    {t(`criteria.operator.${operator}`)}
                                </label>
                            {/each}
                        </div>
                        <InputError message={errors.operators} />
                    </fieldset>
                    <fieldset class="grid gap-2">
                        <legend class="text-sm font-medium">
                            {t('criteria.kinds')}
                        </legend>
                        <div class="flex flex-wrap gap-4">
                            {#each entry.shippedKinds as kind (kind)}
                                <label class="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="kinds[]"
                                        value={kind}
                                        checked={entry.kinds.includes(kind)}
                                    />
                                    {t(`bookings.kind.${kind}`)}
                                </label>
                            {/each}
                        </div>
                        <InputError message={errors.kinds} />
                    </fieldset>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            class="text-destructive-foreground sm:mr-auto"
                            onclick={() => setActive(entry)}
                            data-test="toggle-criterion"
                        >
                            {entry.active
                                ? t('resources.deactivate')
                                : t('resources.reactivate')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onclick={() => (editing = null)}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing}
                            data-test="save-criterion"
                        >
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {/if}
    </DialogContent>
</Dialog>
