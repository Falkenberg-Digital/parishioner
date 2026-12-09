<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, Link, router } from '@inertiajs/svelte';
    import ApprovalsController from '@/actions/App/Adapters/Http/Bookings/ApprovalsController';
    import BookingDocumentsController from '@/actions/App/Adapters/Http/Bookings/BookingDocumentsController';
    import BookingsController from '@/actions/App/Adapters/Http/Bookings/BookingsController';
    import SeriesController from '@/actions/App/Adapters/Http/Bookings/SeriesController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { approvalState, bookingState, organizerMessage } from '@/lib/bookings';
    import type { RentalStatus } from '@/lib/bookings';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { formatBytes, formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { availability, calendar, duplicate, edit, print, show } from '@/routes/bookings';
    import { create as createSeries } from '@/routes/bookings/series';
    import { show as showPerson } from '@/routes/people';
    import { show as showSeries } from '@/routes/series';
    import { download } from '@/routes/bookings/documents';
    import { show as showPost } from '@/routes/posts';
    import { create as createEventPost } from '@/routes/posts/event';
    import { booking as previewBooking } from '@/routes/previews';
    import { index as registrations } from '@/routes/registrations';

    type Detail = {
        id: number;
        kind: string;
        title: string;
        shortTitle: string | null;
        topic: string | null;
        description: string | null;
        internalRemarks: string | null;
        start: number;
        end: number;
        status: string | null;
        organizer: { id: number; name: string } | null;
        contactInternalOnly: boolean;
        rentalStatus: RentalStatus | null;
        renter: string | null;
        renterId: number | null;
        externalPartyName: string | null;
        externalPartyContact: string | null;
        blockReason: string | null;
        blockNote: string | null;
        parishes: string[];
        rooms: string[];
        equipment: string[];
        createdAt: number;
        lastChangedAt: number;
        createdBy: string | null;
        lastChangedBy: string | null;
        deletedAt: number | null;
        contributors: string[];
        contributorIds: number[];
        roles: Shown[];
        services: Shown[];
        publication: string[];
        publicationAreas: string[];
        printChannels: string[];
        advertisingChannels: string[];
        webPublication: string;
        registration?: { deadline: number | null; person: string | null; personId: number | null } | null;
    };
    type Shown = { name: string; key: string | null; person: string | null; note: string | null; personId: number | null };

    type Document = {
        id: number;
        title: string;
        label: string | null;
        fileName: string;
        audience: string;
        type: string;
        bytes: number;
        uploadedAt: number;
        uploadedBy: string | null;
    };
    type Uploads = {
        types: string[];
        accept: string;
        fileMegabytes: number;
        labelLength: number;
        audiences: string[];
    };

    type Approval = { group: 'rooms' | 'equipment'; state: string; mayDecide: boolean };
    type Decision = {
        group: string;
        state: string;
        cause: string;
        changed: string[];
        remark: string | null;
        refers: string | null;
        by: string | null;
        at: number;
    };
    type Conflict = {
        id: number;
        type: string;
        resource: string;
        other: { id: number; title: string } | null;
        from: number;
        until: number;
        detectedAt: number;
        detectedBy: string | null;
        resolvedAt: number | null;
        resolvedBy: string | null;
        resolution: string | null;
        through: 'this' | 'other' | null;
    };

    let {
        booking,
        documents,
        uploads,
        access,
        series,
        approvals,
        conflicts,
        links,
        eventPost,
        back,
    }: {
        booking: Detail;
        documents: Document[];
        uploads: Uploads | null;
        access: { edit: boolean; delete: boolean; missing: string | null; duplicate: boolean; series: boolean };
        series: { id: number; position: string; date: string | null } | null;
        approvals: { groups: Approval[]; history: Decision[]; remarkLength: number };
        conflicts: Conflict[];
        /** The booking's event post, and whether this account may write it (FR-PUB-034, FR-PUB-041). */
        eventPost: { id: number | null; may: boolean };
        links: {
            resources: { kind: string; id: number; label: string }[];
            maintain: boolean;
            organizerEmail: string | null;
        };
        /** The address of the result the booking was opened from. */
        back: string | null;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    const state = $derived(bookingState(booking, t));

    // A person on the booking opens their card, which leads back to this booking as it was opened,
    // with its own way back to the result (FR-DIR-021).
    const here = $derived(back === null ? show(booking.id).url : `${show(booking.id).url}?from=${encodeURIComponent(back)}`);
    const card = (person: number): string => `${showPerson(person).url}?from=${encodeURIComponent(here)}`;
</script>

<AppHead title={booking.title} />

<div class="max-w-3xl space-y-8 p-4">
    <div class="space-y-3">
        {#if back !== null}
            <p class="text-sm">
                <Link href={back} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="back-to-result">
                    {t('bookings.back_to_result')}
                </Link>
            </p>
        {/if}
        <Heading
            level={1}
            title={booking.title}
            description={booking.shortTitle ?? undefined}
        />
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span>{t(`bookings.kind.${booking.kind}`)}</span>
            {#if state !== null}
                <StatusBadge label={state.text} tone={state.tone} />
            {/if}
            {#if booking.deletedAt !== null}
                <StatusBadge label={t('bookings.deleted_state')} tone="danger" />
            {/if}
        </div>
        {#if access.edit}
            <Button onclick={() => router.visit(edit(booking.id))} data-test="edit-booking">
                {t('bookings.edit')}
            </Button>
            {#if booking.deletedAt === null}
                <Button variant="secondary" onclick={() => router.visit(previewBooking(booking.id))} data-test="preview-booking">
                    {t('previews.open')}
                </Button>
            {/if}
        {:else if booking.deletedAt === null && access.missing !== null}
            <p class="text-sm text-muted-foreground" data-test="no-edit">
                {t('bookings.no_edit', { permission: t(access.missing) })}
            </p>
        {/if}
        {#if access.series}
            <Button variant="secondary" onclick={() => router.visit(createSeries(booking.id))} data-test="repeat-booking">
                {t('series.repeat')}
            </Button>
        {/if}
        {#if access.duplicate}
            <Button variant="secondary" onclick={() => router.visit(duplicate(booking.id))} data-test="duplicate-booking">
                {t('bookings.duplicate.action')}
            </Button>
        {/if}
    </div>

    {#if series !== null}
        <section aria-labelledby="series-heading" class="space-y-2" data-test="booking-series">
            <h2 id="series-heading" class="text-base font-medium">{t('series.title')}</h2>
            <p class="text-sm">
                {t(`series.position.${series.position}`)}
                <Link href={showSeries(series.id)} class="underline underline-offset-4">{t('series.open')}</Link>
            </p>
            {#if access.edit}
                <Form {...SeriesController.detach.form(booking.id)}>
                    {#snippet children({ processing })}
                        <Button type="submit" variant="secondary" disabled={processing} data-test="detach-booking">
                            {t('series.detach')}
                        </Button>
                    {/snippet}
                </Form>
                <p class="text-sm text-muted-foreground">{t('series.detach_hint')}</p>
            {/if}
        </section>
    {/if}

    <section aria-labelledby="when-heading" class="space-y-2">
        <h2 id="when-heading" class="text-base font-medium">{t('bookings.section.when')}</h2>
        <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
            <dt class="text-muted-foreground">{t('bookings.field.start')}</dt>
            <dd>{formatDateTime(booking.start, formatting())}</dd>
            <dt class="text-muted-foreground">{t('bookings.field.end')}</dt>
            <dd>{formatDateTime(booking.end, formatting())}</dd>
            {#if booking.topic !== null}
                <dt class="text-muted-foreground">{t('bookings.field.topic')}</dt>
                <dd>{booking.topic}</dd>
            {/if}
            {#if booking.parishes.length > 0}
                <dt class="text-muted-foreground">{t('bookings.field.parishes')}</dt>
                <dd>{booking.parishes.join(', ')}</dd>
            {/if}
        </dl>
    </section>

    {#if booking.organizer !== null || booking.renter !== null || booking.externalPartyName !== null || booking.externalPartyContact !== null}
        <section aria-labelledby="people-heading" class="space-y-2">
            <h2 id="people-heading" class="text-base font-medium">{t('bookings.section.people')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                {#if booking.organizer !== null}
                    <dt class="text-muted-foreground">{t('bookings.field.organizer')}</dt>
                    <dd>
                        <a href={card(booking.organizer.id)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline" data-test="person-link">{booking.organizer.name}</a>
                        {#if booking.contactInternalOnly}
                            <span class="text-muted-foreground">({t('bookings.contact_internal_only')})</span>
                        {/if}
                    </dd>
                {/if}
                {#if booking.renter !== null}
                    <dt class="text-muted-foreground">{t('bookings.field.renter')}</dt>
                    <dd>
                        {#if booking.renterId !== null}
                            <a href={card(booking.renterId)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{booking.renter}</a>
                        {:else}
                            {booking.renter}
                        {/if}
                    </dd>
                {/if}
                {#if booking.externalPartyName !== null}
                    <dt class="text-muted-foreground">{t('bookings.field.external_party_name')}</dt>
                    <dd>{booking.externalPartyName}</dd>
                {/if}
                {#if booking.externalPartyContact !== null}
                    <dt class="text-muted-foreground">{t('bookings.field.external_party_contact')}</dt>
                    <dd class="whitespace-pre-line">{booking.externalPartyContact}</dd>
                {/if}
            </dl>
        </section>
    {/if}

    {#if booking.registration}
        <section aria-labelledby="registration-heading" class="space-y-2" data-test="booking-registration">
            <h2 id="registration-heading" class="text-base font-medium">{t('bookings.registration.title')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                <dt class="text-muted-foreground">{t('bookings.field.registration_deadline')}</dt>
                <dd data-test="registration-deadline">{booking.registration.deadline === null ? t('bookings.registration.no_deadline') : formatDateTime(booking.registration.deadline, formatting())}</dd>
                <dt class="text-muted-foreground">{t('bookings.field.registration_person')}</dt>
                <dd data-test="registration-person">
                    {#if booking.registration.personId !== null && booking.registration.person !== null}
                        <a href={card(booking.registration.personId)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{booking.registration.person}</a>
                    {:else}
                        {t('bookings.registration.no_person')}
                    {/if}
                </dd>
            </dl>
            <Link href={registrations(booking.id)} class="inline-flex min-h-6 items-center text-sm underline-offset-4 hover:underline" data-test="registrations-link">
                {t('bookings.registration.requests')}
            </Link>
        </section>
    {/if}

    {#if booking.contributors.length > 0 || booking.roles.length > 0}
        <section aria-labelledby="roles-heading" class="space-y-2">
            <h2 id="roles-heading" class="text-base font-medium">{t('bookings.field.roles')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                {#each booking.roles as role, index (index)}
                    <dt class="text-muted-foreground">{role.name}</dt>
                    <dd>
                        {#if role.person !== null && role.personId !== null}
                            <a href={card(role.personId)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{role.person}</a>
                        {:else}
                            {role.person ?? t('bookings.unfilled')}
                        {/if}
                        {#if role.note !== null}<span class="block text-muted-foreground whitespace-pre-line">{role.note}</span>{/if}
                    </dd>
                {/each}
                {#if booking.contributors.length > 0}
                    <dt class="text-muted-foreground">{t('bookings.field.contributors')}</dt>
                    <dd>
                        {#each booking.contributors as contributor, index (index)}
                            {#if index > 0}, {/if}<a href={card(booking.contributorIds[index])} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{contributor}</a>
                        {/each}
                    </dd>
                {/if}
            </dl>
        </section>
    {/if}

    {#if booking.services.length > 0}
        <section aria-labelledby="services-heading" class="space-y-2">
            <h2 id="services-heading" class="text-base font-medium">{t('bookings.field.services')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                {#each booking.services as service, index (index)}
                    <dt class="text-muted-foreground">{service.name}</dt>
                    <dd>
                        {#if service.person !== null && service.personId !== null}
                            <a href={card(service.personId)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{service.person}</a>
                        {:else}
                            {service.person ?? t('bookings.unassigned')}
                        {/if}
                        {#if service.note !== null}
                            <span class="block text-muted-foreground whitespace-pre-line">
                                {#if service.key === 'collection'}{t('bookings.field.purpose')}: {/if}{service.note}
                            </span>
                        {/if}
                    </dd>
                {/each}
            </dl>
        </section>
    {/if}

    {#if booking.kind !== 'blocked_period'}
        <section aria-labelledby="publication-heading" class="space-y-2">
            <h2 id="publication-heading" class="text-base font-medium">{t('bookings.field.publication')}</h2>
            <p class="text-sm">
                {booking.publication.length === 0
                    ? t('bookings.publication_none')
                    : booking.publication.map((flag) => t(`bookings.publication.${flag}`)).join(', ')}
            </p>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm" data-test="publication-areas">
                {#if booking.publication.includes('website')}
                    <dt class="text-muted-foreground">{t('bookings.field.web_publication')}</dt>
                    <dd data-test="web-publication">{t(`bookings.web_publication.${booking.webPublication}`)}</dd>
                {/if}
                {#if booking.publicationAreas.length > 0}
                    <dt class="text-muted-foreground">{t('bookings.field.publication_areas')}</dt>
                    <dd>{booking.publicationAreas.join(', ')}</dd>
                {/if}
                {#if booking.printChannels.length > 0}
                    <dt class="text-muted-foreground">{t('bookings.field.print_channels')}</dt>
                    <dd data-test="print-channels">{booking.printChannels.join(', ')}</dd>
                {/if}
                {#if booking.advertisingChannels.length > 0}
                    <dt class="text-muted-foreground">{t('bookings.field.advertising_channels')}</dt>
                    <dd data-test="advertising-channels">{booking.advertisingChannels.join(', ')}</dd>
                {/if}
            </dl>
            {#if eventPost.id !== null}
                <p class="text-sm">
                    <Link href={showPost(eventPost.id)} class="underline underline-offset-4" data-test="event-post-link">{t('bookings.event_post.open')}</Link>
                </p>
            {:else if eventPost.may}
                <Button variant="outline" size="sm" onclick={() => router.visit(createEventPost(booking.id))} data-test="event-post-create">{t('bookings.event_post.create')}</Button>
            {/if}
        </section>
    {/if}

    {#if booking.rooms.length > 0 || booking.equipment.length > 0}
        <section aria-labelledby="resources-heading" class="space-y-2">
            <h2 id="resources-heading" class="text-base font-medium">{t('bookings.section.resources')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                {#each ['room', 'equipment'] as kind (kind)}
                    {@const held = links.resources.filter((resource) => resource.kind === kind)}
                    {#if held.length > 0}
                        <dt class="text-muted-foreground">{t(kind === 'room' ? 'bookings.field.rooms' : 'bookings.field.equipment')}</dt>
                        <dd class="flex flex-wrap gap-x-3" class:font-mono={kind === 'room'}>
                            {#each held as resource (resource.id)}
                                <Link
                                    href={`${availability(booking.id).url}#${resource.kind}-${resource.id}`}
                                    class="inline-flex min-h-6 items-center underline underline-offset-4"
                                    aria-label={t('bookings.links.availability_of', { resource: resource.label })}
                                    data-test="resource-link"
                                >
                                    {resource.label}
                                </Link>
                            {/each}
                        </dd>
                    {/if}
                {/each}
            </dl>
            <p class="text-sm">
                <Link
                    href={availability(booking.id)}
                    class="inline-flex min-h-6 items-center underline underline-offset-4"
                    data-test="availability-link"
                >
                    {t('bookings.links.availability')}
                </Link>
            </p>
        </section>
    {/if}

    {#if booking.deletedAt === null}
        <nav aria-labelledby="links-heading" class="space-y-2" data-test="booking-links">
            <h2 id="links-heading" class="text-base font-medium">{t('bookings.links.title')}</h2>
            <ul class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                <li>
                    <Link href={print(booking.id)} class="inline-flex min-h-6 items-center underline underline-offset-4">
                        {t('bookings.links.print')}
                    </Link>
                </li>
                <li>
                    <a
                        href={calendar(booking.id).url}
                        download
                        class="inline-flex min-h-6 items-center underline underline-offset-4"
                    >
                        {t('bookings.links.calendar')}
                    </a>
                </li>
                {#if links.organizerEmail !== null}
                    <li>
                        <a
                            href={organizerMessage(links.organizerEmail, booking.title, formatDateTime(booking.start, formatting()))}
                            class="inline-flex min-h-6 items-center underline underline-offset-4"
                            data-test="organizer-message"
                        >
                            {t('bookings.links.message')}
                        </a>
                    </li>
                {/if}
            </ul>
        </nav>
    {/if}

    {#if booking.kind !== 'blocked_period' && (booking.rooms.length > 0 || booking.equipment.length > 0)}
        <section aria-labelledby="approval-heading" class="space-y-3" data-test="approvals">
            <h2 id="approval-heading" class="text-base font-medium">{t('bookings.approval.title')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-2 text-sm">
                {#each approvals.groups as approval (approval.group)}
                    {@const shown = approvalState(approval.state)}
                    <dt class="text-muted-foreground">{t(`bookings.approval.group.${approval.group}`)}</dt>
                    <dd data-test={`approval-${approval.group}`}>
                        <StatusBadge label={t(shown.label)} tone={shown.tone} />
                    </dd>
                {/each}
            </dl>
            {#each approvals.groups.filter((approval) => approval.mayDecide) as approval (approval.group)}
                <Form
                    {...ApprovalsController.decide.form([booking.id, approval.group])}
                    class="space-y-3 rounded-lg border border-border p-4"
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                >
                    {#snippet children({ errors, processing })}
                        <fieldset class="space-y-1">
                            <legend class="text-sm font-medium">{t(`bookings.approval.decide.${approval.group}`)}</legend>
                            <div class="flex flex-wrap gap-x-6 gap-y-1">
                                {#each ['approve', 'withhold'] as decision (decision)}
                                    <label class="flex min-h-9 items-center gap-2 text-sm">
                                        <input type="radio" name="decision" value={decision} checked={decision === 'approve'} class="size-4" />
                                        {t(`bookings.approval.${decision}`)}
                                    </label>
                                {/each}
                            </div>
                        </fieldset>
                        <div class="grid gap-1">
                            <Label for={`approval-${approval.group}-remark`}>{t('bookings.approval.remark')}</Label>
                            <textarea
                                id={`approval-${approval.group}-remark`}
                                name="remark"
                                maxlength={approvals.remarkLength}
                                rows="2"
                                class="rounded-md border border-input bg-background px-3 py-2 text-sm"
                            ></textarea>
                        </div>
                        <InputError message={errors[`approval_${approval.group}`]} />
                        <Button type="submit" disabled={processing} data-test={`decide-${approval.group}`}>
                            {t('bookings.approval.record')}
                        </Button>
                    {/snippet}
                </Form>
            {/each}
            {#if approvals.history.length > 0}
                <h3 class="text-sm font-medium">{t('bookings.approval.history')}</h3>
                <ul class="space-y-2 text-sm" data-test="approval-history">
                    {#each approvals.history as decision, index (index)}
                        <li>
                            <span>
                                {t(`bookings.approval.group.${decision.group}`)}: {t(approvalState(decision.state).label)}
                            </span>
                            <span class="block text-muted-foreground">
                                {t('bookings.by', {
                                    time: formatDateTime(decision.at, formatting()),
                                    name: decision.by ?? t('bookings.unknown_account'),
                                })}
                                {#if decision.cause === 'reset'}
                                    · {t('bookings.approval.cause.reset', {
                                        changes: decision.changed.map((change) => t(`bookings.field.${change}`)).join(', '),
                                    })}
                                {:else if decision.cause === 'requirement'}
                                    · {t('bookings.approval.cause.requirement')}
                                {/if}
                            </span>
                            {#if decision.remark !== null}
                                <span class="block whitespace-pre-line">{decision.remark}</span>
                            {/if}
                            {#if decision.refers !== null}
                                <span class="block text-muted-foreground" data-test="approval-refers">{decision.refers}</span>
                            {/if}
                        </li>
                    {/each}
                </ul>
            {/if}
        </section>
    {/if}

    {#if conflicts.length > 0}
        <section aria-labelledby="conflicts-heading" class="space-y-2" data-test="conflicts">
            <h2 id="conflicts-heading" class="text-base font-medium">{t('bookings.conflicts.title')}</h2>
            <ul class="space-y-3 text-sm">
                {#each conflicts as conflict (conflict.id)}
                    <li class="space-y-1" data-test="conflict">
                        <span class="flex flex-wrap items-center gap-2">
                            {#if conflict.resolvedAt === null}
                                <StatusBadge label={t('bookings.conflicts.open')} tone="warning" />
                            {:else}
                                <StatusBadge label={t('bookings.conflicts.resolved_state')} tone="neutral" />
                            {/if}
                            <span class="font-medium">{t(`bookings.conflicts.type.${conflict.type}`)}</span>
                        </span>
                        <span class="block">
                            {t('bookings.conflicts.where', {
                                resource: conflict.resource,
                                from: formatDateTime(conflict.from, formatting()),
                                until: formatDateTime(conflict.until, formatting()),
                            })}
                        </span>
                        {#if conflict.other !== null}
                            <span class="block">
                                {t('bookings.conflicts.other')}
                                <a class="underline" href={show(conflict.other.id).url}>{conflict.other.title}</a>
                            </span>
                        {/if}
                        <span class="block text-muted-foreground">
                            {t('bookings.conflicts.detected', {
                                time: formatDateTime(conflict.detectedAt, formatting()),
                                name: conflict.detectedBy ?? t('bookings.unknown_account'),
                            })}
                        </span>
                        {#if conflict.resolvedAt !== null}
                            <span class="block text-muted-foreground" data-test="conflict-resolution">
                                {t('bookings.conflicts.resolved', {
                                    time: formatDateTime(conflict.resolvedAt, formatting()),
                                    name: conflict.resolvedBy ?? t('bookings.unknown_account'),
                                })}
                                {#if conflict.resolution !== null}
                                    {t(`bookings.conflicts.resolution.${conflict.resolution}`)}
                                {/if}
                                {#if conflict.through !== null}
                                    {t(`bookings.conflicts.through.${conflict.through}`)}
                                {/if}
                            </span>
                        {/if}
                    </li>
                {/each}
            </ul>
        </section>
    {/if}

    {#if booking.blockReason !== null}
        <section aria-labelledby="block-heading" class="space-y-2">
            <h2 id="block-heading" class="text-base font-medium">{t('bookings.field.block_reason')}</h2>
            <p class="text-sm">{booking.blockReason}</p>
            {#if booking.blockNote !== null}
                <p class="text-sm whitespace-pre-line">{booking.blockNote}</p>
            {/if}
        </section>
    {/if}

    {#if booking.description !== null}
        <section aria-labelledby="description-heading" class="space-y-2">
            <h2 id="description-heading" class="text-base font-medium">{t('bookings.field.description')}</h2>
            <p class="text-sm whitespace-pre-line">{booking.description}</p>
        </section>
    {/if}

    {#if booking.internalRemarks !== null}
        <section aria-labelledby="remarks-heading" class="space-y-2 rounded-lg border border-border p-4">
            <h2 id="remarks-heading" class="text-base font-medium">{t('bookings.field.internal_remarks')}</h2>
            <p class="text-sm text-muted-foreground">{t('bookings.internal_hint')}</p>
            <p class="text-sm whitespace-pre-line">{booking.internalRemarks}</p>
        </section>
    {/if}

    <section aria-labelledby="record-heading" class="space-y-2">
        <h2 id="record-heading" class="text-base font-medium">{t('bookings.section.record')}</h2>
        <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
            <dt class="text-muted-foreground">{t('bookings.field.created')}</dt>
            <dd>
                {t('bookings.by', {
                    time: formatDateTime(booking.createdAt, formatting()),
                    name: booking.createdBy ?? t('bookings.unknown_account'),
                })}
            </dd>
            <dt class="text-muted-foreground">{t('bookings.field.last_changed')}</dt>
            <dd>
                {t('bookings.by', {
                    time: formatDateTime(booking.lastChangedAt, formatting()),
                    name: booking.lastChangedBy ?? t('bookings.unknown_account'),
                })}
            </dd>
        </dl>
    </section>

    {#if documents.length > 0 || uploads !== null}
        <section aria-labelledby="documents-heading" class="space-y-3" data-test="documents">
            <h2 id="documents-heading" class="text-base font-medium">{t('documents.title')}</h2>
            {#if documents.length === 0}
                <p class="text-sm text-muted-foreground">{t('documents.none')}</p>
            {/if}
            <ul class="space-y-3">
                {#each documents as document (document.id)}
                    <li class="space-y-2 rounded-lg border border-border p-3 text-sm">
                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <a class="inline-flex min-h-6 items-center font-medium underline" href={download.url([booking.id, document.id])}>
                                {document.title}
                            </a>
                            <span class="text-muted-foreground">
                                {t(`documents.audience.${document.audience}`)} · {document.type} · {formatBytes(document.bytes, formatting())}
                            </span>
                        </div>
                        <p class="text-muted-foreground">
                            {t('bookings.by', {
                                time: formatDateTime(document.uploadedAt, formatting()),
                                name: document.uploadedBy ?? t('bookings.unknown_account'),
                            })}
                            {#if document.label !== null} · {document.fileName}{/if}
                        </p>
                        {#if uploads !== null}
                            <Form
                                {...BookingDocumentsController.update.form([booking.id, document.id])}
                                class="flex flex-wrap items-end gap-2"
                                options={{ preserveScroll: true }}
                            >
                                {#snippet children({ errors, processing })}
                                    <div class="grid min-w-48 flex-1 gap-1">
                                        <Label for={`document-${document.id}-label`}>{t('documents.label')}</Label>
                                        <Input id={`document-${document.id}-label`} name="label" value={document.label ?? ''} maxlength={uploads.labelLength} autocomplete="off" />
                                        <InputError message={errors.label} />
                                    </div>
                                    <div class="grid gap-1">
                                        <Label for={`document-${document.id}-audience`}>{t('documents.audience_label')}</Label>
                                        <select id={`document-${document.id}-audience`} name="audience" value={document.audience} class={field}>
                                            {#each uploads.audiences as audience (audience)}
                                                <option value={audience}>{t(`documents.audience.${audience}`)}</option>
                                            {/each}
                                        </select>
                                    </div>
                                    <Button type="submit" variant="secondary" disabled={processing}>{t('common.save')}</Button>
                                {/snippet}
                            </Form>
                            <div class="flex flex-wrap items-end gap-2">
                                <Form
                                    {...BookingDocumentsController.replace.form([booking.id, document.id])}
                                    class="flex flex-wrap items-end gap-2"
                                    options={{ preserveScroll: true }}
                                >
                                    {#snippet children({ errors, processing })}
                                        <div class="grid gap-1">
                                            <Label for={`document-${document.id}-file`}>{t('documents.replace_file')}</Label>
                                            <input id={`document-${document.id}-file`} type="file" name="file" accept={uploads.accept} required class="min-h-9 text-sm" />
                                            <InputError message={errors.file} />
                                        </div>
                                        <Button type="submit" variant="secondary" disabled={processing}>{t('documents.replace')}</Button>
                                    {/snippet}
                                </Form>
                                <Form
                                    {...BookingDocumentsController.destroy.form([booking.id, document.id])}
                                    options={{ preserveScroll: true }}
                                >
                                    {#snippet children({ processing })}
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={processing}
                                            aria-label={t('documents.remove_named', { title: document.title })}
                                        >
                                            {t('documents.remove')}
                                        </Button>
                                    {/snippet}
                                </Form>
                            </div>
                        {/if}
                    </li>
                {/each}
            </ul>

            {#if uploads !== null}
                <Form
                    {...BookingDocumentsController.store.form(booking.id)}
                    class="space-y-3 rounded-lg border border-border p-4"
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                >
                    {#snippet children({ errors, processing })}
                        <h3 class="text-sm font-medium">{t('documents.add')}</h3>
                        <div class="grid gap-1">
                            <Label for="document-file">{t('documents.file')}</Label>
                            <input id="document-file" type="file" name="file" accept={uploads.accept} required aria-describedby="document-file-hint" class="min-h-9 text-sm" />
                            <p id="document-file-hint" class="text-sm text-muted-foreground">
                                {t('documents.file_hint', { types: uploads.types.join(', '), size: String(uploads.fileMegabytes) })}
                            </p>
                            <InputError message={errors.file} />
                        </div>
                        <div class="grid gap-1">
                            <Label for="document-label">{t('documents.label')}</Label>
                            <Input id="document-label" name="label" maxlength={uploads.labelLength} autocomplete="off" />
                            <InputError message={errors.label} />
                        </div>
                        <fieldset class="space-y-1">
                            <legend class="text-sm font-medium">{t('documents.audience_label')}</legend>
                            <div class="flex flex-wrap gap-x-6 gap-y-1">
                                {#each uploads.audiences as audience (audience)}
                                    <label class="flex min-h-9 items-center gap-2 text-sm">
                                        <input type="radio" name="audience" value={audience} checked={audience === 'internal'} class="size-4" />
                                        {t(`documents.audience.${audience}`)}
                                    </label>
                                {/each}
                            </div>
                            <p class="text-sm text-muted-foreground">{t('documents.audience_hint')}</p>
                        </fieldset>
                        <Button type="submit" disabled={processing} data-test="add-document">{t('documents.add')}</Button>
                    {/snippet}
                </Form>
            {/if}
        </section>
    {/if}

    {#if access.delete}
        <Form
            {...BookingsController.destroy.form(booking.id)}
            class="space-y-3 rounded-lg border border-border p-4"
        >
            {#snippet children({ errors, processing })}
                <h2 class="text-base font-medium">{t('bookings.delete')}</h2>
                <p class="text-sm text-muted-foreground">{t('bookings.delete_hint')}</p>
                <label for="confirm-delete" class="flex min-h-9 items-center gap-2 text-sm">
                    <input id="confirm-delete" type="checkbox" name="confirm" value="1" class="size-4" />
                    {t('bookings.delete_confirm')}
                </label>
                <InputError message={errors.confirm} />
                <Button type="submit" variant="destructive" disabled={processing} data-test="delete-booking">
                    {t('bookings.delete')}
                </Button>
            {/snippet}
        </Form>
    {/if}
</div>
