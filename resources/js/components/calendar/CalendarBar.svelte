<script lang="ts">
    // The first row of a calendar view (ADR-0085 item 22): the title with its period beside it on one
    // baseline, the steps back, to the present and forward, a date field, the larger jumps in a menu,
    // and on the right whatever the view puts there, such as its legend.
    import { router } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import CalendarMenu from '@/components/calendar/CalendarMenu.svelte';
    import { t } from '@/lib/i18n';

    type Step = { href: string; label: string };

    let {
        title,
        navigation,
        period,
        previous,
        present,
        next,
        jumps = [],
        date,
        address,
        aside,
        scope,
    }: {
        title: string;
        /** The accessible name of the steps, such as "Move the week". */
        navigation: string;
        period: string;
        previous: Step;
        present: Step;
        next: Step;
        jumps?: (Step & { key: string })[];
        date: string;
        /** The address of the view at another date. */
        address: (date: string) => string;
        aside?: Snippet;
        /** What the view covers, the list and the parish, said only on paper where the controls are left out (FR-CAL-022). */
        scope?: string;
    } = $props();

    let target = $state('');

    $effect.pre(() => {
        target = date;
    });

    function go(event?: Event) {
        event?.preventDefault();
        if (/^\d{4}-\d{2}-\d{2}$/.test(target) && target !== date) {
            router.visit(address(target));
        }
    }

    const step = 'inline-flex h-8 min-w-8 items-center justify-center rounded-md border border-input bg-background px-2.5 text-sm hover:bg-accent';
</script>

<div class="flex flex-wrap items-center gap-2" data-test="calendar-bar">
    <div class="flex items-baseline gap-2">
        <h1 class="text-lg leading-8 font-semibold">{title}</h1>
        <span class="text-sm leading-8 text-muted-foreground" data-test="calendar-period">{period}</span>
    </div>
    {#if scope}
        <p class="hidden text-sm print:block" data-test="print-scope">{scope}</p>
    {/if}
    <nav aria-label={navigation} class="flex items-center gap-1 print:hidden" data-test="calendar-steps">
        <a href={previous.href} class={step} aria-label={previous.label} title={previous.label} data-test="step-previous"><span aria-hidden="true">‹</span></a>
        <a href={present.href} class={step} data-test="step-today">{present.label}</a>
        <a href={next.href} class={step} aria-label={next.label} title={next.label} data-test="step-next"><span aria-hidden="true">›</span></a>
    </nav>
    <form class="flex items-center gap-1 print:hidden" onsubmit={go} data-test="calendar-go">
        <input
            type="date"
            min="2000-01-01"
            max="2099-12-31"
            aria-label={t('calendar.date')}
            bind:value={target}
            onchange={() => go()}
            class="h-8 w-36 rounded-md border border-input bg-background px-2 text-sm"
            data-test="calendar-date"
        />
        <button type="submit" class="sr-only">{t('calendar.go')}</button>
    </form>
    {#if jumps.length > 0}
        <div class="print:hidden">
            <CalendarMenu label={t('calendar.jump')} test="calendar-jump">
                {#each jumps as jump (jump.key)}
                    <a href={jump.href} class="rounded-sm px-1 py-0.5 hover:bg-accent" data-test={`step-${jump.key}`}>{jump.label}</a>
                {/each}
            </CalendarMenu>
        </div>
    {/if}
    {#if aside}
        <div class="ml-auto flex min-w-0 flex-wrap items-center gap-x-4 gap-y-1 text-sm">
            {@render aside()}
        </div>
    {/if}
</div>
