<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, router } from '@inertiajs/svelte';
    import BookingsController from '@/actions/App/Adapters/Http/Bookings/BookingsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { bookingState } from '@/lib/bookings';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { edit } from '@/routes/bookings';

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
        rentalStatus: string | null;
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
        roles: Shown[];
        services: Shown[];
        publication: string[];
    };
    type Shown = { name: string; key: string | null; person: string | null; note: string | null };

    let {
        booking,
        access,
    }: {
        booking: Detail;
        access: { edit: boolean; delete: boolean; missing: string | null };
    } = $props();

    const state = $derived(bookingState(booking));
</script>

<AppHead title={booking.title} />

<div class="max-w-3xl space-y-8 p-4">
    <div class="space-y-3">
        <Heading
            level={1}
            title={booking.title}
            description={booking.shortTitle ?? undefined}
        />
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span>{t(`bookings.kind.${booking.kind}`)}</span>
            {#if state !== null}
                <StatusBadge label={t(state.label)} tone={state.tone} />
            {/if}
            {#if booking.deletedAt !== null}
                <StatusBadge label={t('bookings.deleted_state')} tone="danger" />
            {/if}
        </div>
        {#if access.edit}
            <Button onclick={() => router.visit(edit(booking.id))} data-test="edit-booking">
                {t('bookings.edit')}
            </Button>
        {:else if booking.deletedAt === null && access.missing !== null}
            <p class="text-sm text-muted-foreground" data-test="no-edit">
                {t('bookings.no_edit', { permission: t(access.missing) })}
            </p>
        {/if}
    </div>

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

    {#if booking.organizer !== null || booking.externalPartyName !== null || booking.externalPartyContact !== null}
        <section aria-labelledby="people-heading" class="space-y-2">
            <h2 id="people-heading" class="text-base font-medium">{t('bookings.section.people')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                {#if booking.organizer !== null}
                    <dt class="text-muted-foreground">{t('bookings.field.organizer')}</dt>
                    <dd>
                        {booking.organizer.name}
                        {#if booking.contactInternalOnly}
                            <span class="text-muted-foreground">({t('bookings.contact_internal_only')})</span>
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

    {#if booking.contributors.length > 0 || booking.roles.length > 0}
        <section aria-labelledby="roles-heading" class="space-y-2">
            <h2 id="roles-heading" class="text-base font-medium">{t('bookings.field.roles')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                {#each booking.roles as role, index (index)}
                    <dt class="text-muted-foreground">{role.name}</dt>
                    <dd>
                        {role.person ?? t('bookings.unfilled')}
                        {#if role.note !== null}<span class="block text-muted-foreground whitespace-pre-line">{role.note}</span>{/if}
                    </dd>
                {/each}
                {#if booking.contributors.length > 0}
                    <dt class="text-muted-foreground">{t('bookings.field.contributors')}</dt>
                    <dd>{booking.contributors.join(', ')}</dd>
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
                        {service.person ?? t('bookings.unassigned')}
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
        </section>
    {/if}

    {#if booking.rooms.length > 0 || booking.equipment.length > 0}
        <section aria-labelledby="resources-heading" class="space-y-2">
            <h2 id="resources-heading" class="text-base font-medium">{t('bookings.section.resources')}</h2>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                {#if booking.rooms.length > 0}
                    <dt class="text-muted-foreground">{t('bookings.field.rooms')}</dt>
                    <dd class="font-mono">{booking.rooms.join(', ')}</dd>
                {/if}
                {#if booking.equipment.length > 0}
                    <dt class="text-muted-foreground">{t('bookings.field.equipment')}</dt>
                    <dd>{booking.equipment.join(', ')}</dd>
                {/if}
            </dl>
        </section>
    {/if}

    {#if booking.blockReason !== null}
        <section aria-labelledby="block-heading" class="space-y-2">
            <h2 id="block-heading" class="text-base font-medium">{t('bookings.field.block_reason')}</h2>
            <p class="text-sm">{t(`bookings.block_reason.${booking.blockReason}`)}</p>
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
