<script module lang="ts">
    import { index as lists } from '@/routes/lists';

    export const layout = {
        breadcrumbs: [{ title: 'nav.lists', href: lists() }],
    };
</script>

<script lang="ts">
    // A file export of one saved list (FR-LST-061, INT-EXP-001 to INT-EXP-005, INT-EXP-009 to
    // INT-EXP-015, INT-EXP-021, ADR-0103): the format, the columns, the containment and the document
    // options. The form is sent as a plain request, so the browser receives the file itself; a large
    // export is made in the background and listed under the account's exports.
    import { Link, page } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';
    import { index as exportsPage } from '@/routes/exports';
    import { show } from '@/routes/lists';
    import { store } from '@/routes/lists/export';

    let {
        list,
        view,
        formats,
        papers,
        containments,
        limits,
    }: {
        list: { id: number; name: string };
        view: Record<string, string>;
        formats: string[];
        papers: string[];
        containments: string[];
        limits: { cap: number; atOnce: number; days: number; title: number; remark: number };
    } = $props();

    const errors = $derived((page.props.errors ?? {}) as Record<string, string>);
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    // svelte-ignore state_referenced_locally
    let format = $state(formats[0] ?? 'pdf');
    let containment = $state('none');
    const back = $derived(show(list.id, { query: view }));
</script>

<AppHead title={t('exports.title', { name: list.name })} />

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} title={t('exports.title', { name: list.name })} description={t('exports.description', { atOnce: limits.atOnce, cap: limits.cap, days: limits.days })} />

    <p class="text-sm">
        <Link href={back} class="underline underline-offset-4" data-test="back-to-list">{t('exports.back')}</Link>
        ·
        <Link href={exportsPage()} class="underline underline-offset-4">{t('exports.mine')}</Link>
    </p>

    <form method="post" action={store(list.id).url} class="space-y-6" data-test="export-form">
        {#each Object.entries(view) as [key, value] (key)}
            <input type="hidden" name={`view[${key}]`} {value} />
        {/each}

        <fieldset class="grid gap-3 rounded-lg border border-border p-4">
            <legend class="px-1 text-sm font-medium">{t('exports.format')}</legend>
            {#each formats as offered (offered)}
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" name="format" value={offered} bind:group={format} data-test={`format-${offered}`} />
                    {t(`exports.formats.${offered}`)}
                </label>
            {/each}
            <InputError message={errors.format} />
        </fieldset>

        {#if format === 'xlsx'}
            <fieldset class="grid gap-3 rounded-lg border border-border p-4">
                <legend class="px-1 text-sm font-medium">{t('exports.columns')}</legend>
                <label class="flex items-center gap-2 text-sm"><input type="radio" name="columns" value="shown" checked /> {t('exports.columns_shown')}</label>
                <label class="flex items-center gap-2 text-sm"><input type="radio" name="columns" value="all" /> {t('exports.columns_all')}</label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="end_columns" value="0" />
                    <input type="checkbox" name="end_columns" value="1" />
                    {t('exports.end_columns')}
                </label>
            </fieldset>
        {:else if format !== 'pdf'}
            <p class="text-sm text-muted-foreground">{t('exports.csv_columns')}</p>
        {/if}

        <fieldset class="grid gap-3 rounded-lg border border-border p-4">
            <legend class="px-1 text-sm font-medium">{t('exports.containment')}</legend>
            {#each containments as offered (offered)}
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" name="containment" value={offered} bind:group={containment} data-test={`containment-${offered}`} />
                    {t(`exports.contain.${offered}`)}
                </label>
            {/each}
            {#if containment === 'rows'}
                <label class="grid gap-1 text-sm">
                    <span>{t('exports.rows')}</span>
                    <input class={field} type="number" name="rows" min="1" max={limits.cap} required />
                </label>
            {:else if containment === 'dates'}
                <div class="flex flex-wrap gap-3">
                    <label class="grid gap-1 text-sm"><span>{t('exports.from')}</span><input class={field} type="date" name="from" required /></label>
                    <label class="grid gap-1 text-sm"><span>{t('exports.until')}</span><input class={field} type="date" name="until" required /></label>
                </div>
            {:else if containment === 'pages'}
                <div class="flex flex-wrap gap-3">
                    <label class="grid gap-1 text-sm"><span>{t('exports.first_page')}</span><input class={field} type="number" name="first_page" min="1" required /></label>
                    <label class="grid gap-1 text-sm"><span>{t('exports.last_page')}</span><input class={field} type="number" name="last_page" min="1" required /></label>
                </div>
            {/if}
            <InputError message={errors.containment ?? errors.rows ?? errors.from ?? errors.until ?? errors.first_page ?? errors.last_page} />
        </fieldset>

        {#if format === 'pdf'}
            <fieldset class="grid gap-3 rounded-lg border border-border p-4">
                <legend class="px-1 text-sm font-medium">{t('exports.document')}</legend>
                <div class="flex flex-wrap gap-3">
                    <label class="grid gap-1 text-sm">
                        <span>{t('exports.paper')}</span>
                        <select class={field} name="paper">
                            {#each papers as paper (paper)}
                                <option value={paper}>{t(`exports.papers.${paper}`)}</option>
                            {/each}
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm">
                        <span>{t('exports.orientation')}</span>
                        <select class={field} name="landscape">
                            <option value="0">{t('exports.portrait')}</option>
                            <option value="1">{t('exports.landscape')}</option>
                        </select>
                    </label>
                </div>
                <label class="grid gap-1 text-sm">
                    <span>{t('exports.document_title')}</span>
                    <input class={field} name="title" maxlength={limits.title} />
                </label>
                <label class="grid gap-1 text-sm">
                    <span>{t('exports.remark')}</span>
                    <textarea class="min-h-20 rounded-md border border-input bg-background p-3 text-sm" name="remark" maxlength={limits.remark}></textarea>
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="long_names" value="0" />
                    <input type="checkbox" name="long_names" value="1" />
                    {t('exports.long_names')}
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="buildings" value="0" />
                    <input type="checkbox" name="buildings" value="1" />
                    {t('exports.buildings')}
                </label>
            </fieldset>
        {/if}

        <Button type="submit" data-test="export">{t('exports.submit')}</Button>
    </form>
</div>
