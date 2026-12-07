<script module lang="ts">
    import { edit } from '@/routes/weekly-agenda';

    export const layout = {
        breadcrumbs: [{ title: 'settings.nav.weekly_agenda', href: edit() }],
    };
</script>

<script lang="ts">
    // The weekly agenda (FR-LST-023, ADR-0085 item 5): what the week view shows when its address
    // names no list. One setting on the page, saved with its own button.
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n';
    import { update } from '@/routes/weekly-agenda';

    let {
        choice,
        list,
        lists,
        errors = {},
    }: {
        choice: string;
        list: number | null;
        lists: { value: string; name: string; mark: string | null }[];
        errors?: Record<string, string>;
    } = $props();

    let chosen = $state('main');
    let named = $state('');

    $effect.pre(() => {
        chosen = choice;
        named = list === null ? (lists[0]?.value ?? '') : String(list);
    });

    function save(event: SubmitEvent) {
        event.preventDefault();
        router.put(update().url, { choice: chosen, list: chosen === 'list' ? named : null }, { preserveScroll: true });
    }

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead title={t('settings.nav.weekly_agenda')} />

<h1 class="sr-only">{t('settings.nav.weekly_agenda')}</h1>

<div class="space-y-6">
    <Heading variant="small" title={t('settings.nav.weekly_agenda')} description={t('calendar.agenda.description')} />

    <form class="space-y-4" onsubmit={save} data-test="weekly-agenda">
        <fieldset class="space-y-2 text-sm">
            <legend class="sr-only">{t('calendar.agenda.choice')}</legend>
            {#each ['main', 'all', 'list'] as offered (offered)}
                <label class="flex items-center gap-2">
                    <input type="radio" name="choice" value={offered} bind:group={chosen} class="size-4 accent-primary" data-test={`agenda-${offered}`} />
                    {t(`calendar.agenda.${offered}`)}
                </label>
            {/each}
        </fieldset>
        {#if chosen === 'list'}
            <div class="grid gap-1">
                <Label for="agenda-list">{t('calendar.list')}</Label>
                <select id="agenda-list" class={field} bind:value={named} data-test="agenda-list">
                    {#each lists as offered (offered.value)}
                        <option value={offered.value}>{offered.name}</option>
                    {/each}
                </select>
            </div>
        {/if}
        <InputError message={errors.list} />
        <Button type="submit" data-test="save-agenda">{t('common.save')}</Button>
    </form>
</div>
