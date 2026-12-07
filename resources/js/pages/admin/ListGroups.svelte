<script module lang="ts">
    import { index } from '@/routes/admin/list-groups';

    export const layout = {
        breadcrumbs: [{ title: 'list_groups.title', href: index() }],
    };
</script>

<script lang="ts">
    // The tenant's list groups (ADR-0076 item 10) as a list page (ADR-0066, ADR-0068): read-only rows
    // in display order, one dialog to add or edit a group with its names per language, and the
    // deactivated groups behind a switch.
    import { Form, page, router } from '@inertiajs/svelte';
    import ListGroupsController from '@/actions/App/Adapters/Http/Administration/ListGroupsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import ReorderList from '@/components/resources/ReorderList.svelte';
    import TranslationFields from '@/components/translations/TranslationFields.svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Switch } from '@/components/ui/switch';
    import { t } from '@/lib/i18n';
    import { visible as shown, wholeListSteps } from '@/lib/ordering';
    import type { Translations } from '@/lib/translations';

    type Group = {
        id: number;
        name: string;
        original: string;
        translations: Translations;
        active: boolean;
        ungrouped: boolean;
    };

    let {
        groups,
        limits,
        locales,
    }: {
        groups: Group[];
        limits: { name: number };
        locales: string[];
    } = $props();

    // One group at a time: the dialog edits `group`, or adds a new one when `group` is null.
    let editing = $state<{ group: Group | null } | null>(null);

    // Deactivated groups are hidden unless asked for, and always come last (ADR-0068).
    let showOff = $state(false);
    const deactivated = $derived(
        groups.filter((group) => !group.active).length,
    );

    // The server moves a group one place per request; `steps` counts places in the list as shown.
    async function move(group: Group, steps: number): Promise<void> {
        const whole = wholeListSteps(groups, group, steps, showOff);
        const action = ListGroupsController.move.form(group.id).action;
        for (let done = 0; done < Math.abs(whole); done++) {
            await new Promise<void>((resolve) =>
                router.post(
                    action,
                    { step: Math.sign(whole) },
                    { preserveScroll: true, onFinish: () => resolve() },
                ),
            );
        }
    }

    function setActive(group: Group): void {
        const form = ListGroupsController.activate.form(group.id);
        router.put(
            form.action,
            { active: group.active ? '0' : '1' },
            { preserveScroll: true, onSuccess: () => (editing = null) },
        );
    }
</script>

<AppHead title={t('list_groups.title')} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading
        level={1}
        title={t('list_groups.title')}
        description={t('list_groups.description')}
    />

    <section class="space-y-3" aria-labelledby="groups-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="groups-heading" class="text-base font-medium">
                {t('list_groups.list')}
            </h2>
            <div class="flex flex-wrap items-center gap-4">
                {#if deactivated > 0 || showOff}
                    <label class="flex items-center gap-2 text-sm">
                        {t('resources.show_deactivated', {
                            count: String(deactivated),
                        })}
                        <Switch
                            bind:checked={showOff}
                            data-test="show-deactivated"
                        />
                    </label>
                {/if}
                <Button
                    type="button"
                    onclick={() => (editing = { group: null })}
                    data-test="add-group"
                >
                    {t('list_groups.add')}
                </Button>
            </div>
        </div>

        <ReorderList
            items={shown(groups, showOff)}
            label={(group) => group.name}
            onmove={move}
            test="group"
        >
            {#snippet row(group)}
                <div
                    class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3"
                >
                    <div>
                        <p class="font-medium">{group.name}</p>
                        {#if group.ungrouped}
                            <p class="text-sm text-muted-foreground">
                                {t('list_groups.ungrouped')}
                            </p>
                        {/if}
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        {#if !group.active}
                            <StatusBadge
                                label={t('catalogs.deactivated')}
                                tone="neutral"
                            />
                        {/if}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onclick={() => (editing = { group })}
                            data-test="edit-group"
                        >
                            {t('common.edit')}<span class="sr-only">
                                {group.name}</span
                            >
                        </Button>
                    </div>
                </div>
            {/snippet}
        </ReorderList>
    </section>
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
            {@const group = editing.group}
            <DialogTitle>{group ? group.name : t('list_groups.add')}</DialogTitle
            >
            <Form
                {...group
                    ? ListGroupsController.update.form(group.id)
                    : ListGroupsController.store.form()}
                class="grid gap-4"
                options={{ preserveScroll: true }}
                onSuccess={() => (editing = null)}
            >
                {#snippet children({ errors, processing })}
                    <div class="grid gap-1">
                        <Label for="group-name">{t('catalogs.name')}</Label>
                        <Input
                            id="group-name"
                            name="name"
                            defaultValue={group?.name ?? ''}
                            required
                            maxlength={limits.name}
                            autocomplete="off"
                        />
                        <InputError message={errors.name} />
                    </div>
                    <TranslationFields
                        id="group-translations"
                        {locales}
                        translations={group?.translations ?? {}}
                        original={group?.original ?? ''}
                        maxlength={limits.name}
                        {errors}
                    />
                    <DialogFooter>
                        {#if group && !group.ungrouped}
                            <Button
                                type="button"
                                variant="ghost"
                                class="text-destructive-foreground sm:mr-auto"
                                onclick={() => setActive(group)}
                                data-test="toggle-group"
                            >
                                {group.active
                                    ? t('resources.deactivate')
                                    : t('resources.reactivate')}
                            </Button>
                        {/if}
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
                            data-test="save-group"
                        >
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                {/snippet}
            </Form>
        {/if}
    </DialogContent>
</Dialog>
