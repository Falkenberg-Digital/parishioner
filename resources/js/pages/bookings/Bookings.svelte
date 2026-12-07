<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    // The booking list (ADR-0081): the result view of the reader's main list, or of "everything
    // current" for a reader who chose none, with the way to a new booking.
    import { Link, router } from '@inertiajs/svelte';
    import type { ComponentProps } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import ResultTable from '@/components/lists/ResultTable.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';
    import { joined, viewQuery } from '@/lib/results';
    import type { ViewState } from '@/lib/results';
    import { create, index as list } from '@/routes/bookings';
    import { columns as keepColumns, index as lists, show } from '@/routes/lists';

    let {
        list: shown,
        view,
        result,
        mayCreate,
    }: {
        /** The list the page shows, and whether the reader chose it as their main list. */
        list: { id: number; name: string; chosen: boolean };
        view: ViewState;
        result: ComponentProps<typeof ResultTable>['result'];
        mayCreate: boolean;
    } = $props();

    function address(next: ViewState): string {
        return joined(list().url, viewQuery(next));
    }
</script>

<AppHead title={t('bookings.title')} />

<div class="max-w-7xl space-y-6 p-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <Heading level={1} title={t('bookings.title')} description={t('bookings.description')} />
        {#if mayCreate}
            <Button onclick={() => router.visit(create())} data-test="create-booking">
                {t('bookings.create')}
            </Button>
        {/if}
    </div>

    <p class="text-sm" data-test="shown-list">
        {t(shown.chosen ? 'bookings.list.main' : 'bookings.list.fallback')}
        <Link href={show(shown.id)} class="inline-flex min-h-6 items-center font-medium underline underline-offset-4" data-test="open-list">
            {shown.name}
        </Link>
        {#if !shown.chosen}
            <Link href={lists()} class="ml-3 inline-flex min-h-6 items-center underline underline-offset-4" data-test="choose-main-list">
                {t('bookings.list.choose')}
            </Link>
        {/if}
    </p>

    {#if result === null}
        <p role="alert" class="text-sm text-destructive" data-test="list-invalid">{t('lists.invalid')}</p>
    {:else}
        <section class="space-y-4" aria-labelledby="bookings-result">
            <h2 id="bookings-result" class="sr-only">{t('search.result.title')}</h2>
            <ResultTable {result} {view} {address} columns={(names) => router.put(keepColumns(shown.id).url, { columns: names }, { preserveScroll: true })} />
        </section>
    {/if}
</div>
