<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/bookings';

    type Printed = {
        id: number;
        kind: string;
        title: string;
        start: number;
        end: number;
        shortTitle: string | null;
        topic: string | null;
        description: string | null;
        organizer: string | null;
        externalPartyName: string | null;
        parishes: string[];
        rooms: string[];
        equipment: string[];
        documents: string[];
    };

    let { booking }: { booking: Printed } = $props();

    const rows = $derived(
        [
            [t('bookings.field.start'), formatDateTime(booking.start, formatting())],
            [t('bookings.field.end'), formatDateTime(booking.end, formatting())],
            [t('bookings.field.topic'), booking.topic ?? ''],
            [t('bookings.field.parishes'), booking.parishes.join(', ')],
            [t('bookings.field.rooms'), booking.rooms.join(', ')],
            [t('bookings.field.equipment'), booking.equipment.join(', ')],
            [t('bookings.field.organizer'), booking.organizer ?? ''],
            [t('bookings.field.external_party_name'), booking.externalPartyName ?? ''],
        ].filter(([, value]) => value !== ''),
    );
</script>

<AppHead title={booking.title} />

<main class="mx-auto max-w-3xl space-y-6 bg-background p-8 text-foreground">
    <div class="flex flex-wrap items-center gap-4 print:hidden">
        <Button onclick={() => window.print()} data-test="print-booking">{t('print.action')}</Button>
        <Link href={show(booking.id)} class="inline-flex min-h-6 items-center text-sm underline underline-offset-4">
            {t('availability.back')}
        </Link>
    </div>

    <header class="space-y-1">
        <p class="text-sm text-muted-foreground">{t(`bookings.kind.${booking.kind}`)}</p>
        <h1 class="text-2xl font-semibold">{booking.title}</h1>
        {#if booking.shortTitle !== null}<p>{booking.shortTitle}</p>{/if}
    </header>

    <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm" data-test="print-fields">
        {#each rows as [label, value] (label)}
            <dt class="text-muted-foreground">{label}</dt>
            <dd>{value}</dd>
        {/each}
    </dl>

    {#if booking.description !== null}
        <p class="text-sm whitespace-pre-line">{booking.description}</p>
    {/if}

    {#if booking.documents.length > 0}
        <section aria-labelledby="print-documents" class="space-y-1 text-sm">
            <h2 id="print-documents" class="font-medium">{t('print.documents')}</h2>
            <ul class="list-disc pl-5">
                {#each booking.documents as document, index (index)}
                    <li>{document}</li>
                {/each}
            </ul>
        </section>
    {/if}
</main>
