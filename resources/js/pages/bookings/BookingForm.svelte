<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import BookingsController from '@/actions/App/Adapters/Http/Bookings/BookingsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n';

    type Choice = { id: number; name: string };
    type Values = {
        id: number;
        kind: string;
        title: string;
        short_title: string;
        topic: string;
        description: string;
        internal_remarks: string;
        start: string;
        end: string;
        status: string | null;
        organizer: number | null;
        contact_internal_only: boolean;
        rental_status: string | null;
        external_party_name: string;
        external_party_contact: string;
        block_reason: string | null;
        block_note: string;
        parishes: number[];
        rooms: number[];
        equipment: number[];
    };

    let {
        booking,
        parishes,
        rooms,
        equipment,
        people,
        kinds,
        statuses,
        rentalStatuses,
        blockReasons,
        limits,
    }: {
        booking: Values | null;
        parishes: Choice[];
        rooms: Choice[];
        equipment: Choice[];
        people: Choice[];
        kinds: string[];
        statuses: string[];
        rentalStatuses: string[];
        blockReasons: string[];
        limits: Record<string, number>;
    } = $props();

    // The kind of a new booking is chosen here; a stored booking keeps its kind (FR-EVT-002).
    let chosenKind = $state('event');
    const kind = $derived(booking?.kind ?? chosenKind);
    const title = $derived(booking === null ? t('bookings.create') : t('bookings.edit'));
    const form = $derived(
        booking === null
            ? BookingsController.store.form()
            : BookingsController.update.form(booking.id),
    );

    const field =
        'w-full rounded-md border border-input bg-background px-3 py-2 text-sm';
</script>

<AppHead {title} />

{#snippet choices(name: string, legend: string, options: Choice[], chosen: number[], error: string | undefined, required: boolean)}
    <fieldset class="space-y-2">
        <legend class="text-sm font-medium">
            {legend}
            {#if required}<span class="text-muted-foreground"> ({t('bookings.required')})</span>{/if}
        </legend>
        {#if options.length === 0}
            <p class="text-sm text-muted-foreground">{t('bookings.no_choices')}</p>
        {/if}
        <div class="flex flex-wrap gap-x-6 gap-y-1">
            {#each options as option (option.id)}
                <label class="flex min-h-9 items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        name={`${name}[]`}
                        value={String(option.id)}
                        checked={chosen.includes(option.id)}
                        class="size-4"
                    />
                    {option.name}
                </label>
            {/each}
        </div>
        <InputError message={error} />
    </fieldset>
{/snippet}

{#snippet text(name: string, label: string, value: string, limit: number, error: string | undefined, required = false)}
    <div class="grid gap-1">
        <Label for={`booking-${name}`}>
            {label}
            {#if required}<span class="text-muted-foreground"> ({t('bookings.required')})</span>{/if}
        </Label>
        <Input id={`booking-${name}`} {name} {value} maxlength={limit} {required} autocomplete="off" />
        <InputError message={error} />
    </div>
{/snippet}

{#snippet area(name: string, label: string, value: string, limit: number, error: string | undefined)}
    <div class="grid gap-1">
        <Label for={`booking-${name}`}>{label}</Label>
        <textarea id={`booking-${name}`} {name} maxlength={limit} rows="4" class={field}>{value}</textarea>
        <InputError message={error} />
    </div>
{/snippet}

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} {title} description={t('bookings.form_hint')} />

    <Form {...form} class="space-y-6">
        {#snippet children({ errors, processing })}
            {#if booking === null}
                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium">{t('bookings.field.kind')}</legend>
                    <div class="flex flex-wrap gap-x-6 gap-y-1">
                        {#each kinds as option (option)}
                            <label class="flex min-h-9 items-center gap-2 text-sm">
                                <input
                                    type="radio"
                                    name="kind"
                                    value={option}
                                    bind:group={chosenKind}
                                    class="size-4"
                                />
                                {t(`bookings.kind.${option}`)}
                            </label>
                        {/each}
                    </div>
                    <InputError message={errors.kind} />
                </fieldset>
            {:else}
                <p class="text-sm">
                    {t('bookings.field.kind')}: {t(`bookings.kind.${kind}`)}
                </p>
            {/if}

            {@render text('title', t('bookings.field.title'), booking?.title ?? '', limits.title, errors.title, true)}
            <div class="grid gap-4 sm:grid-cols-2">
                {@render text('short_title', t('bookings.field.short_title'), booking?.short_title ?? '', limits.shortTitle, errors.short_title)}
                {@render text('topic', t('bookings.field.topic'), booking?.topic ?? '', limits.topic, errors.topic)}
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div class="grid gap-1">
                    <Label for="booking-start">
                        {t('bookings.field.start')}
                        <span class="text-muted-foreground"> ({t('bookings.required')})</span>
                    </Label>
                    <Input id="booking-start" name="start" type="datetime-local" value={booking?.start ?? ''} required />
                    <InputError message={errors.start} />
                </div>
                <div class="grid gap-1">
                    <Label for="booking-end">{t('bookings.field.end')}</Label>
                    <Input id="booking-end" name="end" type="datetime-local" value={booking?.end ?? ''} />
                    <InputError message={errors.end} />
                </div>
                <div class="grid gap-1">
                    <Label for="booking-duration">{t('bookings.field.duration')}</Label>
                    <Input id="booking-duration" name="duration" type="number" min="1" step="1" />
                    <InputError message={errors.duration} />
                </div>
            </div>
            <p class="text-sm text-muted-foreground">{t('bookings.duration_hint')}</p>

            {#if kind === 'event'}
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1">
                        <Label for="booking-status">{t('bookings.field.status')}</Label>
                        <select id="booking-status" name="status" value={booking?.status ?? 'confirmed'} class={field}>
                            {#each statuses as option (option)}
                                <option value={option}>{t(`bookings.status.${option}`)}</option>
                            {/each}
                        </select>
                        <InputError message={errors.status} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="booking-organizer">
                            {t('bookings.field.organizer')}
                            <span class="text-muted-foreground"> ({t('bookings.required')})</span>
                        </Label>
                        <select
                            id="booking-organizer"
                            name="organizer"
                            value={booking?.organizer === null || booking === null ? '' : String(booking.organizer)}
                            class={field}
                            required
                        >
                            <option value="">{t('bookings.choose_person')}</option>
                            {#each people as person (person.id)}
                                <option value={String(person.id)}>{person.name}</option>
                            {/each}
                        </select>
                        <InputError message={errors.organizer} />
                    </div>
                </div>
                <label for="booking-contact-internal" class="flex min-h-9 items-center gap-2 text-sm">
                    <input type="hidden" name="contact_internal_only" value="0" />
                    <input
                        id="booking-contact-internal"
                        type="checkbox"
                        name="contact_internal_only"
                        value="1"
                        checked={booking?.contact_internal_only ?? false}
                        class="size-4"
                    />
                    {t('bookings.field.contact_internal_only')}
                </label>
            {:else if kind === 'rental'}
                <div class="grid gap-1">
                    <Label for="booking-rental-status">
                        {t('bookings.field.rental_status')}
                        <span class="text-muted-foreground"> ({t('bookings.required')})</span>
                    </Label>
                    <select id="booking-rental-status" name="rental_status" value={booking?.rental_status ?? 'requested'} class={field}>
                        {#each rentalStatuses as option (option)}
                            <option value={option}>{t(`bookings.rental_status.${option}`)}</option>
                        {/each}
                    </select>
                    <InputError message={errors.rental_status} />
                </div>
                {@render text('external_party_name', t('bookings.field.external_party_name'), booking?.external_party_name ?? '', limits.partyName, errors.external_party_name)}
                {@render area('external_party_contact', t('bookings.field.external_party_contact'), booking?.external_party_contact ?? '', limits.partyContact, errors.external_party_contact)}
            {:else}
                <div class="grid gap-1">
                    <Label for="booking-block-reason">
                        {t('bookings.field.block_reason')}
                        <span class="text-muted-foreground"> ({t('bookings.required')})</span>
                    </Label>
                    <select id="booking-block-reason" name="block_reason" value={booking?.block_reason ?? 'other'} class={field}>
                        {#each blockReasons as option (option)}
                            <option value={option}>{t(`bookings.block_reason.${option}`)}</option>
                        {/each}
                    </select>
                    <InputError message={errors.block_reason} />
                </div>
                {@render area('block_note', t('bookings.field.block_note'), booking?.block_note ?? '', limits.blockNote, errors.block_note)}
            {/if}

            {@render choices('parishes', t('bookings.field.parishes'), parishes, booking?.parishes ?? [], errors.parishes, kind !== 'blocked_period')}
            {@render choices('rooms', t('bookings.field.rooms'), rooms, booking?.rooms ?? [], errors.rooms, false)}
            {@render choices('equipment', t('bookings.field.equipment'), equipment, booking?.equipment ?? [], errors.equipment, false)}

            {@render area('description', t('bookings.field.description'), booking?.description ?? '', limits.description, errors.description)}
            {@render area('internal_remarks', t('bookings.field.internal_remarks'), booking?.internal_remarks ?? '', limits.remarks, errors.internal_remarks)}
            <p class="text-sm text-muted-foreground">{t('bookings.internal_hint')}</p>

            <Button type="submit" disabled={processing} data-test="save-booking">
                {t('common.save')}
            </Button>
        {/snippet}
    </Form>
</div>
