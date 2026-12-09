<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, page } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import BookingsController from '@/actions/App/Adapters/Http/Bookings/BookingsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/bookings';

    type Choice = { id: number; name: string };
    type Warning = { key: string; text: string };
    type Resembling = { key: string; id: number; title: string; start: number; organizer: string | null; rooms: string[] };
    type Entry = Choice & { key: string | null };
    type Assignment = { entry: number; person: number | null; note: string };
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
        rental_status: number | null;
        renter: number | null;
        external_party_name: string;
        external_party_contact: string;
        block_reason: number | null;
        block_note: string;
        parishes: number[];
        rooms: number[];
        equipment: number[];
        contributors: number[];
        roles: Assignment[];
        services: Assignment[];
        publish_website: boolean;
        publish_local_press: boolean;
        publish_notice_board: boolean;
        publication_areas: number[];
        print_channels: number[];
        advertising_channels: number[];
        registration_deadline?: string;
        registration_person?: number | null;
    };

    let {
        booking,
        parishes,
        rooms,
        equipment,
        people,
        roles,
        services,
        kinds,
        statuses,
        rentalStatuses,
        blockReasons,
        publicationAreas,
        printChannels = [],
        advertisingChannels = [],
        registration = false,
        limits,
        duplicate = null,
        inSeries = false,
        slot = null,
    }: {
        booking: Values | null;
        parishes: Choice[];
        rooms: Choice[];
        equipment: Choice[];
        people: Choice[];
        roles: Entry[];
        services: Entry[];
        kinds: string[];
        statuses: string[];
        rentalStatuses: Entry[];
        blockReasons: Entry[];
        publicationAreas: Choice[];
        printChannels?: Choice[];
        advertisingChannels?: Choice[];
        /** Whether the tenant has event registration on (FR-REG-001). */
        registration?: boolean;
        limits: Record<string, number>;
        duplicate?: { source: number; documents: { id: number; title: string }[] } | null;
        inSeries?: boolean;
        /** The free slot of the day-by-resource view a new booking starts from (FR-CAL-054). */
        slot?: { start: string; end: string; rooms: number[]; equipment: number[] } | null;
    } = $props();

    // Soft conflicts and tight turnarounds of the last save, to be confirmed by saving again (ADR-0055 item 5).
    const warnings = $derived(((page.flash as { warnings?: Warning[] } | undefined)?.warnings ?? []) as Warning[]);

    // Bookings the last save resembles, to be confirmed by saving again (FR-EVT-030, ADR-0065).
    const duplicates = $derived(((page.flash as { duplicates?: Resembling[] } | undefined)?.duplicates ?? []) as Resembling[]);

    // The kind of a new booking is chosen here; a stored booking keeps its kind (FR-EVT-002).
    let chosenKind = $state(untrack(() => kinds[0] ?? 'event'));
    const kind = $derived(booking?.kind ?? chosenKind);
    // A duplicate is a new booking filled from its source (FR-SER-001, ADR-0058 item 1).
    const creating = $derived(booking === null || duplicate !== null);
    const title = $derived.by(() => {
        if (duplicate !== null) {
            return t('bookings.duplicate.title');
        }

        return booking === null ? t('bookings.create') : t('bookings.edit');
    });
    const form = $derived(
        booking === null || duplicate !== null
            ? BookingsController.store.form()
            : BookingsController.update.form(booking.id),
    );

    // Rows the user adds and removes before saving (ADR-0052); each keeps its own key for the list.
    type Row = Assignment & { row: number };
    let next = 0;
    const rows = (given: Assignment[]): Row[] => given.map((a) => ({ ...a, row: next++ }));
    // The rows start from the stored booking once; the page is loaded again after a save.
    const stored = untrack(() => booking);
    let contributorRows = $state((stored?.contributors ?? []).map((person) => ({ person, row: next++ })));
    let roleRows = $state(rows(stored?.roles ?? []));
    let serviceRows = $state(rows(stored?.services ?? []));
    const collection = (entry: number): boolean =>
        services.find((service) => service.id === entry)?.key === 'collection';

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

{#snippet assignments(
    name: string,
    legend: string,
    entryName: string,
    entryLabel: string,
    personLabel: string,
    nobody: string,
    entries: Entry[],
    list: Row[],
    noteLimit: number,
    add: string,
    error: string | undefined,
)}
    <fieldset class="space-y-3">
        <legend class="text-sm font-medium">{legend}</legend>
        {#each list as item, index (item.row)}
            <div class="grid gap-2 rounded-md border border-border p-3 sm:grid-cols-[1fr_1fr_2fr_auto] sm:items-end">
                <div class="grid gap-1">
                    <Label for={`${name}-${item.row}-entry`}>{entryLabel}</Label>
                    <select id={`${name}-${item.row}-entry`} name={`${name}[${index}][${entryName}]`} bind:value={item.entry} class={field}>
                        {#each entries as entry (entry.id)}
                            <option value={entry.id}>{entry.name}</option>
                        {/each}
                    </select>
                </div>
                <div class="grid gap-1">
                    <Label for={`${name}-${item.row}-person`}>{personLabel}</Label>
                    <select id={`${name}-${item.row}-person`} name={`${name}[${index}][person]`} bind:value={item.person} class={field}>
                        <option value={null}>{nobody}</option>
                        {#each people as person (person.id)}
                            <option value={person.id}>{person.name}</option>
                        {/each}
                    </select>
                </div>
                <div class="grid gap-1">
                    <Label for={`${name}-${item.row}-note`}>
                        {name === 'services' && collection(item.entry) ? t('bookings.field.purpose') : t('bookings.field.note')}
                    </Label>
                    <Input id={`${name}-${item.row}-note`} name={`${name}[${index}][note]`} bind:value={item.note} maxlength={noteLimit} autocomplete="off" />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    aria-label={t('bookings.remove_row', { number: String(index + 1) })}
                    onclick={() => list.splice(index, 1)}
                >
                    {t('bookings.remove')}
                </Button>
            </div>
        {/each}
        {#if entries.length === 0}
            <p class="text-sm text-muted-foreground">{t('bookings.no_choices')}</p>
        {:else}
            <Button
                type="button"
                variant="outline"
                onclick={() => list.push({ entry: entries[0].id, person: null, note: '', row: next++ })}
            >
                {add}
            </Button>
        {/if}
        <InputError message={error} />
    </fieldset>
{/snippet}

{#snippet text(name: string, label: string, value: string, limit: number, error: string | undefined, required = false)}
    <div class="grid gap-1">
        <Label for={`booking-${name}`}>
            {label}
            {#if required}<span class="text-muted-foreground"> ({t('bookings.required')})</span>{/if}
        </Label>
        <Input id={`booking-${name}`} {name} defaultValue={value} maxlength={limit} {required} autocomplete="off" />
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
                {#if creating}
                    <input type="hidden" name="kind" value={kind} />
                {/if}
            {/if}

            {#if duplicate !== null}
                <input type="hidden" name="source" value={duplicate.source} />
                <div class="space-y-2 rounded-md border border-border p-4" data-test="duplicate-note">
                    <p class="text-sm">{t('bookings.duplicate.not_copied')}</p>
                    {#if duplicate.documents.length > 0}
                        <fieldset class="space-y-1">
                            <legend class="text-sm font-medium">{t('bookings.duplicate.documents')}</legend>
                            {#each duplicate.documents as document (document.id)}
                                <label class="flex min-h-9 items-center gap-2 text-sm">
                                    <input type="checkbox" name="documents[]" value={document.id} checked class="size-4" />
                                    {document.title}
                                </label>
                            {/each}
                        </fieldset>
                    {/if}
                </div>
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
                    <Input id="booking-start" name="start" type="datetime-local" value={booking?.start ?? slot?.start ?? ''} required />
                    <InputError message={errors.start} />
                </div>
                <div class="grid gap-1">
                    <Label for="booking-end">{t('bookings.field.end')}</Label>
                    <Input id="booking-end" name="end" type="datetime-local" value={booking?.end ?? slot?.end ?? ''} />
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

                <fieldset class="space-y-3">
                    <legend class="text-sm font-medium">{t('bookings.field.contributors')}</legend>
                    {#each contributorRows as item, index (item.row)}
                        <div class="flex flex-wrap items-end gap-2">
                            <div class="grid min-w-48 flex-1 gap-1">
                                <Label for={`contributor-${item.row}`}>{t('bookings.field.person')}</Label>
                                <select id={`contributor-${item.row}`} name="contributors[]" bind:value={item.person} class={field}>
                                    {#each people as person (person.id)}
                                        <option value={person.id}>{person.name}</option>
                                    {/each}
                                </select>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                aria-label={t('bookings.remove_row', { number: String(index + 1) })}
                                onclick={() => contributorRows.splice(index, 1)}
                            >
                                {t('bookings.remove')}
                            </Button>
                        </div>
                    {/each}
                    {#if people.length > 0}
                        <Button
                            type="button"
                            variant="outline"
                            onclick={() => contributorRows.push({ person: people[0].id, row: next++ })}
                        >
                            {t('bookings.add_contributor')}
                        </Button>
                    {/if}
                    <InputError message={errors.contributors} />
                </fieldset>

                {@render assignments('roles', t('bookings.field.roles'), 'role', t('bookings.field.role'), t('bookings.field.person'), t('bookings.unfilled'), roles, roleRows, limits.roleNote, t('bookings.add_role'), errors.roles)}
                {@render assignments('services', t('bookings.field.services'), 'service', t('bookings.field.service'), t('bookings.field.responsible'), t('bookings.unassigned'), services, serviceRows, limits.serviceNote, t('bookings.add_service'), errors.services)}
                <p class="text-sm text-muted-foreground">{t('bookings.notes_hint')}</p>
                {#if registration}
                    <fieldset class="grid gap-3 sm:grid-cols-2" data-test="booking-registration">
                        <legend class="mb-2 text-sm font-medium">{t('bookings.registration.title')}</legend>
                        <div class="grid gap-1">
                            <Label for="booking-registration-deadline">{t('bookings.field.registration_deadline')}</Label>
                            <Input
                                id="booking-registration-deadline"
                                name="registration_deadline"
                                type="datetime-local"
                                value={booking?.registration_deadline ?? ''}
                                data-test="booking-registration-deadline"
                            />
                            <InputError message={errors.registration_deadline} />
                        </div>
                        <div class="grid gap-1">
                            <Label for="booking-registration-person">{t('bookings.field.registration_person')}</Label>
                            <select
                                id="booking-registration-person"
                                name="registration_person"
                                value={booking?.registration_person == null ? '' : String(booking.registration_person)}
                                class={field}
                                data-test="booking-registration-person"
                            >
                                <option value="">{t('bookings.registration.no_person')}</option>
                                {#each people as person (person.id)}
                                    <option value={String(person.id)}>{person.name}</option>
                                {/each}
                            </select>
                            <InputError message={errors.registration_person} />
                        </div>
                    </fieldset>
                {/if}
            {:else if kind === 'rental'}
                <div class="grid gap-1">
                    <Label for="booking-rental-status">
                        {t('bookings.field.rental_status')}
                        <span class="text-muted-foreground"> ({t('bookings.required')})</span>
                    </Label>
                    <select
                        id="booking-rental-status"
                        name="rental_status"
                        value={String(booking?.rental_status ?? rentalStatuses.find((option) => option.key === 'requested')?.id ?? '')}
                        class={field}
                    >
                        {#each rentalStatuses as option (option.id)}
                            <option value={String(option.id)}>{option.name}</option>
                        {/each}
                    </select>
                    <InputError message={errors.rental_status} />
                </div>
                <div class="grid gap-1">
                    <Label for="booking-renter">{t('bookings.field.renter')}</Label>
                    <select
                        id="booking-renter"
                        name="renter"
                        value={booking?.renter === null || booking === null ? '' : String(booking.renter)}
                        aria-describedby="booking-renter-hint"
                        class={field}
                    >
                        <option value="">{t('bookings.renter_external')}</option>
                        {#each people as person (person.id)}
                            <option value={String(person.id)}>{person.name}</option>
                        {/each}
                    </select>
                    <p id="booking-renter-hint" class="text-sm text-muted-foreground">{t('bookings.renter_hint')}</p>
                    <InputError message={errors.renter} />
                </div>
                {@render text('external_party_name', t('bookings.field.external_party_name'), booking?.external_party_name ?? '', limits.partyName, errors.external_party_name)}
                {@render area('external_party_contact', t('bookings.field.external_party_contact'), booking?.external_party_contact ?? '', limits.partyContact, errors.external_party_contact)}
            {:else}
                <div class="grid gap-1">
                    <Label for="booking-block-reason">
                        {t('bookings.field.block_reason')}
                        <span class="text-muted-foreground"> ({t('bookings.required')})</span>
                    </Label>
                    <select
                        id="booking-block-reason"
                        name="block_reason"
                        value={String(booking?.block_reason ?? blockReasons[0]?.id ?? '')}
                        class={field}
                    >
                        {#each blockReasons as option (option.id)}
                            <option value={String(option.id)}>{option.name}</option>
                        {/each}
                    </select>
                    <InputError message={errors.block_reason} />
                </div>
                {@render area('block_note', t('bookings.field.block_note'), booking?.block_note ?? '', limits.blockNote, errors.block_note)}
                <p class="text-sm text-muted-foreground">{booking === null ? t('bookings.block_targets_hint') : t('bookings.block_target_hint')}</p>
            {/if}

            {#if kind !== 'blocked_period'}
                <fieldset class="space-y-2">
                    <legend class="text-sm font-medium">{t('bookings.field.publication')}</legend>
                    <div class="flex flex-wrap gap-x-6 gap-y-1">
                        {#each [['publish_website', 'website', booking?.publish_website], ['publish_local_press', 'local_press', booking?.publish_local_press], ['publish_notice_board', 'notice_board', booking?.publish_notice_board]] as const as [name, label, checked] (name)}
                            <label class="flex min-h-9 items-center gap-2 text-sm">
                                <input type="hidden" {name} value="0" />
                                <input type="checkbox" {name} value="1" checked={checked ?? false} class="size-4" />
                                {t(`bookings.publication.${label}`)}
                            </label>
                        {/each}
                    </div>
                    <p class="text-sm text-muted-foreground">{t('bookings.publication_hint')}</p>
                </fieldset>
                {#if publicationAreas.length > 0}
                    {@render choices('publication_areas', t('bookings.field.publication_areas'), publicationAreas, booking?.publication_areas ?? [], errors.publication_areas, false)}
                {/if}
                {#if printChannels.length > 0}
                    {@render choices('print_channels', t('bookings.field.print_channels'), printChannels, booking?.print_channels ?? [], errors.print_channels, false)}
                {/if}
                {#if advertisingChannels.length > 0}
                    {@render choices('advertising_channels', t('bookings.field.advertising_channels'), advertisingChannels, booking?.advertising_channels ?? [], errors.advertising_channels, false)}
                {/if}
            {/if}

            {@render choices('parishes', t('bookings.field.parishes'), parishes, booking?.parishes ?? [], errors.parishes, kind !== 'blocked_period')}
            {@render choices('rooms', t('bookings.field.rooms'), rooms, booking?.rooms ?? slot?.rooms ?? [], errors.rooms, false)}
            {@render choices('equipment', t('bookings.field.equipment'), equipment, booking?.equipment ?? slot?.equipment ?? [], errors.equipment, false)}

            {@render area('description', t('bookings.field.description'), booking?.description ?? '', limits.description, errors.description)}
            {@render area('internal_remarks', t('bookings.field.internal_remarks'), booking?.internal_remarks ?? '', limits.remarks, errors.internal_remarks)}
            <p class="text-sm text-muted-foreground">{t('bookings.internal_hint')}</p>

            {#if warnings.length > 0}
                <div role="alert" class="space-y-2 rounded-md border border-border bg-muted p-4" data-test="booking-warnings">
                    <h2 class="font-medium">{t('bookings.warnings.title')}</h2>
                    <InputError message={errors.warnings} />
                    <ul class="list-disc space-y-1 pl-5 text-sm">
                        {#each warnings as warning (warning.key)}
                            <li>{warning.text}</li>
                            <input type="hidden" name="confirmed[]" value={warning.key} />
                        {/each}
                    </ul>
                </div>
            {/if}

            {#if duplicates.length > 0}
                <div role="alert" class="space-y-2 rounded-md border border-border bg-muted p-4" data-test="booking-duplicates">
                    <h2 class="font-medium">{t('bookings.duplicates.title')}</h2>
                    <InputError message={errors.duplicates} />
                    <ul class="space-y-1 text-sm">
                        {#each duplicates as resembling (resembling.key)}
                            <li>
                                <a
                                    href={show(resembling.id).url}
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex min-h-6 items-center font-medium underline underline-offset-4"
                                >
                                    {resembling.title}
                                    <span class="sr-only">{t('common.opens_new_tab')}</span>
                                </a>
                                <span class="block text-muted-foreground">
                                    {[formatDateTime(resembling.start, formatting()), resembling.organizer, resembling.rooms.join(', ')]
                                        .filter((part) => part !== null && part !== '')
                                        .join(' · ')}
                                </span>
                                <input type="hidden" name="confirmed[]" value={resembling.key} />
                            </li>
                        {/each}
                    </ul>
                    <p class="text-sm text-muted-foreground">{t('bookings.duplicates.hint')}</p>
                </div>
            {/if}

            {#if inSeries && !creating}
                <fieldset class="space-y-1" data-test="series-scope">
                    <legend class="text-sm font-medium">{t('series.scope.legend')}</legend>
                    <label class="flex min-h-9 items-center gap-2 text-sm">
                        <input type="radio" name="scope" value="booking" checked class="size-4" />
                        {t('series.scope.booking')}
                    </label>
                    <label class="flex min-h-9 items-center gap-2 text-sm">
                        <input type="radio" name="scope" value="series" class="size-4" />
                        {t('series.scope.series')}
                    </label>
                    <p class="text-sm text-muted-foreground">{t('series.scope.hint')}</p>
                </fieldset>
            {/if}

            <Button type="submit" disabled={processing} data-test="save-booking">
                {warnings.length > 0 || duplicates.length > 0 ? t('bookings.warnings.confirm') : t('common.save')}
            </Button>
        {/snippet}
    </Form>
</div>
