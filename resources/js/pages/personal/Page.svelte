<script lang="ts">
    // A personal page (FR-LST-076, FR-LST-077, ADR-0084 items 7 to 9): one person's assignments,
    // read without a sign-in. Nothing here can be changed and nothing leads to another page.
    import AppHead from '@/components/AppHead.svelte';
    import { formatDate, formatTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';

    let {
        person,
        tenant,
        from,
        until,
        expiresAt,
        more,
        max,
        assignments,
    }: {
        person: string;
        tenant: string;
        /** The first and the last day of the period, as Unix seconds within those days. */
        from: number;
        until: number;
        expiresAt: number;
        more: boolean;
        max: number;
        assignments: { title: string; start: number; end: number; rooms: string[]; parts: string[] }[];
    } = $props();

    const format = formatting();
    const sameDay = (first: number, second: number) => formatDate(first, format) === formatDate(second, format);
</script>

<AppHead title={t('personal.page.title', { name: person })} />

<main class="mx-auto max-w-3xl space-y-4 p-4 sm:p-6" data-test="personal-page">
    <header class="space-y-1">
        <p class="text-sm text-muted-foreground" data-test="personal-tenant">{tenant}</p>
        <h1 class="text-xl font-medium">{t('personal.page.title', { name: person })}</h1>
        <p class="text-sm" data-test="personal-period">
            {t('personal.page.period', { from: formatDate(from, format), until: formatDate(until, format) })}
        </p>
    </header>

    {#if assignments.length === 0}
        <p class="text-sm text-muted-foreground" data-test="personal-none">{t('personal.page.none')}</p>
    {:else}
        <!-- One block per booking, so that a small screen reads it without scrolling sideways (FR-LST-076 criterion 4). -->
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each assignments as assignment, position (position)}
                <li class="space-y-1 p-3" data-test="personal-assignment">
                    <p class="font-medium">{assignment.title}</p>
                    <dl class="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-0.5 text-sm">
                        <dt class="text-muted-foreground">{t('personal.column.date')}</dt>
                        <dd>
                            {formatDate(assignment.start, format)}{#if !sameDay(assignment.start, assignment.end)}
                                – {formatDate(assignment.end, format)}{/if}
                        </dd>
                        <dt class="text-muted-foreground">{t('personal.column.time')}</dt>
                        <dd>{formatTime(assignment.start, format)} – {formatTime(assignment.end, format)}</dd>
                        {#if assignment.rooms.length > 0}
                            <dt class="text-muted-foreground">{t('bookings.field.rooms')}</dt>
                            <dd>{assignment.rooms.join(', ')}</dd>
                        {/if}
                        <dt class="text-muted-foreground">{t('personal.column.part')}</dt>
                        <dd data-test="personal-part">{assignment.parts.join(', ')}</dd>
                    </dl>
                </li>
            {/each}
        </ul>
        {#if more}
            <p class="text-sm text-muted-foreground" data-test="personal-more">{t('personal.page.more', { max })}</p>
        {/if}
    {/if}

    <p class="text-sm text-muted-foreground" data-test="personal-expires">
        {t('personal.page.expires', { date: formatDate(expiresAt, format) })}
    </p>
</main>
