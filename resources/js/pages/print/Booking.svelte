<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { Label } from '@/components/ui/label';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { print, show } from '@/routes/bookings';

    type Assignment = { name: string; person: string | null };

    // The public fields of the booking page (FR-EVT-041, INT-EXP-017).
    type Printed = {
        id: number;
        kind: string;
        title: string;
        start: number;
        end: number;
        shortTitle: string | null;
        topic: string | null;
        description: string | null;
        status: string | null;
        rentalStatus: { name: string } | null;
        organizer: string | null;
        renter: string | null;
        externalPartyName: string | null;
        blockReason: string | null;
        blockNote: string | null;
        parishes: string[];
        rooms: string[];
        equipment: string[];
        contributors: string[];
        roles: Assignment[];
        services: Assignment[];
        publication: string[];
        publicationAreas: string[];
        printChannels: string[];
        advertisingChannels: string[];
    };

    let { booking, documents, paper, papers }: { booking: Printed; documents: string[]; paper: string; papers: string[] } = $props();

    const assigned = (assignments: Assignment[]): string =>
        assignments.map((assignment) => [assignment.name, assignment.person].filter((part) => part !== null && part !== '').join(': ')).join('; ');

    const rows = $derived(
        [
            [t('bookings.field.start'), formatDateTime(booking.start, formatting())],
            [t('bookings.field.end'), formatDateTime(booking.end, formatting())],
            [t('bookings.field.status'), booking.status === null ? '' : t(`bookings.status.${booking.status}`)],
            [t('bookings.field.rental_status'), booking.rentalStatus?.name ?? ''],
            [t('bookings.field.block_reason'), booking.blockReason ?? ''],
            [t('bookings.field.topic'), booking.topic ?? ''],
            [t('bookings.field.parishes'), booking.parishes.join(', ')],
            [t('bookings.field.rooms'), booking.rooms.join(', ')],
            [t('bookings.field.equipment'), booking.equipment.join(', ')],
            [t('bookings.field.organizer'), booking.organizer ?? ''],
            [t('bookings.field.renter'), booking.renter ?? ''],
            [t('bookings.field.external_party_name'), booking.externalPartyName ?? ''],
            [t('bookings.field.contributors'), booking.contributors.join(', ')],
            [t('bookings.field.roles'), assigned(booking.roles)],
            [t('bookings.field.services'), assigned(booking.services)],
            [
                t('bookings.field.publication'),
                booking.publication.length === 0 ? t('bookings.publication_none') : booking.publication.map((flag) => t(`bookings.publication.${flag}`)).join(', '),
            ],
            [t('bookings.field.publication_areas'), booking.publicationAreas.join(', ')],
            [t('bookings.field.print_channels'), booking.printChannels.join(', ')],
            [t('bookings.field.advertising_channels'), booking.advertisingChannels.join(', ')],
        ].filter(([, value]) => value !== ''),
    );

    function choose(event: Event) {
        router.get(print(booking.id).url, { paper: (event.currentTarget as HTMLSelectElement).value }, { preserveScroll: true, replace: true });
    }
</script>

<AppHead title={booking.title} />

<!-- One page of the chosen paper: the page names its size, the text is set small and long texts are cut in print (INT-EXP-017 criterion 3). -->
<main class={['mx-auto max-w-3xl space-y-6 bg-background p-8 text-foreground print:max-w-none print:space-y-3 print:p-0 print:text-xs', `print-page-${paper}`]}>
    <div class="flex flex-wrap items-end gap-4 print:hidden">
        <div class="grid gap-1">
            <Label for="print-paper">{t('exports.paper')}</Label>
            <select id="print-paper" class="h-9 rounded-md border border-input bg-background px-2 text-sm" value={paper} onchange={choose} data-test="print-paper">
                {#each papers as option (option)}
                    <option value={option}>{t(`exports.papers.${option}`)}</option>
                {/each}
            </select>
        </div>
        <Button onclick={() => window.print()} data-test="print-booking">{t('print.action')}</Button>
        <Link href={show(booking.id)} class="inline-flex min-h-6 items-center text-sm underline underline-offset-4">
            {t('availability.back')}
        </Link>
    </div>

    <header class="space-y-1">
        <p class="text-sm text-muted-foreground print:text-xs">{t(`bookings.kind.${booking.kind}`)}</p>
        <h1 class="text-2xl font-semibold print:text-lg">{booking.title}</h1>
        {#if booking.shortTitle !== null}<p>{booking.shortTitle}</p>{/if}
    </header>

    <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm print:text-xs" data-test="print-fields">
        {#each rows as [label, value] (label)}
            <dt class="text-muted-foreground">{label}</dt>
            <dd>{value}</dd>
        {/each}
    </dl>

    {#if booking.description !== null}
        <p class="text-sm whitespace-pre-line print:line-clamp-6 print:text-xs">{booking.description}</p>
    {/if}

    {#if booking.blockNote !== null}
        <p class="text-sm whitespace-pre-line print:line-clamp-4 print:text-xs">{booking.blockNote}</p>
    {/if}

    {#if documents.length > 0}
        <section aria-labelledby="print-documents" class="space-y-1 text-sm print:text-xs">
            <h2 id="print-documents" class="font-medium">{t('print.documents')}</h2>
            <ul class="list-disc pl-5">
                {#each documents as document, index (index)}
                    <li>{document}</li>
                {/each}
            </ul>
        </section>
    {/if}
</main>
