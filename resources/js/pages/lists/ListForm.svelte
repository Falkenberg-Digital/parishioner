<script module lang="ts">
    import { index } from '@/routes/lists';

    export const layout = {
        breadcrumbs: [{ title: 'lists.title', href: index() }],
    };
</script>

<script lang="ts">
    // The editor of a saved list (ADR-0079 item 10): its name and where it stands, and its
    // definition with the rows of the ad-hoc search and all four linkages, and its columns and
    // sort order (ADR-0080). A new list and an existing one are edited by the same page.
    import { page, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import DefinitionView from '@/components/lists/DefinitionView.svelte';
    import CriteriaEditor from '@/components/lists/CriteriaEditor.svelte';
    import PresentationEditor from '@/components/lists/PresentationEditor.svelte';
    import TranslationFields from '@/components/translations/TranslationFields.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n';
    import { listPayload } from '@/lib/lists';
    import type { OfferedColumn, ShownColumn, SortRow } from '@/lib/lists';
    import type { Choice, SearchCriterion, SearchRow } from '@/lib/search';
    import type { Translations } from '@/lib/translations';
    import { show, store, update } from '@/routes/lists';

    let {
        criteria,
        sections,
        common,
        choices,
        columns,
        colours,
        list,
        groups,
        printChannels = [],
        visibilities,
        accounts,
        limits,
        locales,
    }: {
        criteria: SearchCriterion[];
        sections: string[];
        common: string[];
        choices: Record<string, Choice[]>;
        /** The attributes a column or a sort criterion may name. */
        columns: OfferedColumn[];
        /** The attributes a list may colour its bookings by. */
        colours: { name: string; label: string }[];
        list: {
            id: number | null;
            name: string;
            description: string;
            group: number | null;
            print_channel?: number | null;
            visibility: string;
            owner: number | null;
            kinds: string[];
            rows: SearchRow[];
            columns: ShownColumn[];
            sort: SortRow[];
            colour: string;
            translations: Translations;
            original: string;
        };
        groups: { id: number; name: string }[];
        /** The print channels a list may be filed under (FR-PUB-054). */
        printChannels?: { id: number; name: string }[];
        visibilities: string[];
        /** The accounts an administrator may move the list to; empty for everybody else. */
        accounts: { id: number; name: string }[];
        limits: { name: number; description: number; columns: number; label: number; sorts: number };
        locales: string[];
    } = $props();

    const LINKAGES = ['and', 'or', 'prioritised_and', 'prioritised_or'];
    const card = 'rounded-lg border border-border p-4';
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    let kinds = $state<string[]>([]);
    let rows = $state<SearchRow[]>([]);
    let shown = $state<ShownColumn[]>([]);
    let sort = $state<SortRow[]>([]);
    let saving = $state(false);
    // The editor shows the list the server sent, again after every visit.
    $effect.pre(() => {
        kinds = [...list.kinds];
        rows = list.rows.map((row) => ({ ...row, v: [...row.v] }));
        shown = list.columns.map((column) => ({ ...column }));
        sort = list.sort.map((level) => ({ ...level }));
    });

    const errors = $derived((page.props.errors ?? {}) as Record<string, string | undefined>);

    function save(event: SubmitEvent) {
        event.preventDefault();
        const data = listPayload(new FormData(event.currentTarget as HTMLFormElement), kinds, rows, shown, sort);
        const options = { preserveScroll: true, onStart: () => (saving = true), onFinish: () => (saving = false) };

        if (list.id === null) {
            router.post(store().url, data, options);
        } else {
            router.put(update(list.id).url, data, options);
        }
    }
</script>

<AppHead title={list.id === null ? t('lists.form.new') : list.name} />

<form class="max-w-6xl px-4 pb-8" onsubmit={save} data-test="list-form">
    <div class="sticky top-0 z-10 flex flex-wrap items-center gap-2 bg-background py-3">
        <h1 class="mr-auto text-xl font-semibold tracking-tight">
            {list.id === null ? t('lists.form.new') : t('lists.form.edit', { name: list.name })}
        </h1>
        <Button type="button" variant="outline" onclick={() => router.visit(list.id === null ? index().url : show(list.id).url)}>
            {t('common.cancel')}
        </Button>
        <Button type="submit" disabled={saving} data-test="save-list">{t('common.save')}</Button>
    </div>

    <div class="grid items-start gap-4 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-4">
            <section class={card}>
                <h2 class="text-base font-medium">{t('search.rows.title')}</h2>
                {#if rows.length > 0}
                    <div class="rounded-lg bg-muted/50 p-3" data-test="definition-summary">
                        <DefinitionView {criteria} {choices} {kinds} {rows} />
                    </div>
                {/if}
                <InputError message={errors.definition} />
                <CriteriaEditor {criteria} {sections} {common} {choices} bind:kinds bind:rows linkages={LINKAGES} {errors} />
            </section>
            <section class={card}>
                <PresentationEditor offered={columns} bind:columns={shown} bind:sort {colours} colour={list.colour} {limits} {errors} part="columns" />
            </section>
            <section class={card}>
                <PresentationEditor offered={columns} bind:columns={shown} bind:sort {colours} colour={list.colour} {limits} {errors} part="sort" />
            </section>
        </div>

        <aside class="space-y-4">
            <section class="{card} grid gap-3" aria-labelledby="list-general">
                <h2 id="list-general" class="text-base font-medium">{t('lists.form.general')}</h2>
                <div class="grid gap-1">
                    <Label for="list-name">{t('catalogs.name')}</Label>
                    <Input id="list-name" name="name" value={list.name} required maxlength={limits.name} autocomplete="off" />
                    <InputError message={errors.name} />
                </div>
                <div class="grid gap-1">
                    <Label for="list-description">{t('lists.field.description')}</Label>
                    <Input id="list-description" name="description" value={list.description} maxlength={limits.description} autocomplete="off" />
                    <InputError message={errors.description} />
                </div>
                <div class="grid gap-1">
                    <Label for="list-group">{t('lists.field.group')}</Label>
                    <select id="list-group" name="group" class={field} value={list.group === null ? '' : String(list.group)}>
                        <option value="">{t('lists.group.none')}</option>
                        {#each groups as group (group.id)}
                            <option value={String(group.id)}>{group.name}</option>
                        {/each}
                    </select>
                    <InputError message={errors.group} />
                </div>
                {#if printChannels.length > 0}
                    <div class="grid gap-1">
                        <Label for="list-print-channel">{t('lists.field.print_channel')}</Label>
                        <select
                            id="list-print-channel"
                            name="print_channel"
                            class={field}
                            value={list.print_channel == null ? '' : String(list.print_channel)}
                            aria-describedby="list-print-channel-hint"
                            data-test="list-print-channel"
                        >
                            <option value="">{t('lists.print_channel.none')}</option>
                            {#each printChannels as channel (channel.id)}
                                <option value={String(channel.id)}>{channel.name}</option>
                            {/each}
                        </select>
                        <p id="list-print-channel-hint" class="text-xs text-muted-foreground">{t('lists.print_channel.hint')}</p>
                        <InputError message={errors.print_channel} />
                    </div>
                {/if}
                <div class="grid gap-1">
                    <Label for="list-visibility">{t('lists.field.visibility')}</Label>
                    <select id="list-visibility" name="visibility" class={field} value={list.visibility}>
                        {#each visibilities.includes(list.visibility) ? visibilities : [list.visibility, ...visibilities] as visibility (visibility)}
                            <option value={visibility}>{t(`lists.visibility.${visibility}`)}</option>
                        {/each}
                    </select>
                    <InputError message={errors.visibility} />
                </div>
                {#if accounts.length > 0}
                    <div class="grid gap-1">
                        <Label for="list-owner">{t('lists.field.owner')}</Label>
                        <select id="list-owner" name="owner" class={field} value={list.owner === null ? '' : String(list.owner)}>
                            {#if list.owner === null}
                                <option value="">{t('lists.owner.none')}</option>
                            {/if}
                            {#each accounts as account (account.id)}
                                <option value={String(account.id)}>{account.name}</option>
                            {/each}
                        </select>
                    </div>
                {/if}
                <PresentationEditor offered={columns} bind:columns={shown} bind:sort {colours} colour={list.colour} {limits} {errors} part="colour" />
            </section>
            {#if list.id !== null}
                <section class={card}>
                    <TranslationFields id="list-translations" {locales} translations={list.translations} original={list.original} maxlength={limits.name} {errors} />
                </section>
            {/if}
        </aside>
    </div>
</form>
