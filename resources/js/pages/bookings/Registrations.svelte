<script module lang="ts">
    import { index } from '@/routes/bookings';

    export const layout = {
        breadcrumbs: [{ title: 'bookings.title', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, Link } from '@inertiajs/svelte';
    import RegistrationsController from '@/actions/App/Adapters/Http/Registration/RegistrationsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/bookings';

    type Entry = {
        id: number;
        name: string;
        person: string | null;
        email: string | null;
        phone: string | null;
        status: string;
        recordedAt: number;
    };

    let {
        booking,
        deadline,
        contact,
        entries,
        counts,
        statuses,
        mayRecord,
        mayChange,
        readsContacts,
        people,
        limits,
    }: {
        booking: { id: number; title: string; start: number };
        deadline: number | null;
        contact: string | null;
        entries: Entry[];
        counts: Record<string, number>;
        statuses: string[];
        mayRecord: boolean;
        mayChange: boolean;
        readsContacts: boolean;
        people: { id: number; name: string }[];
        limits: { name: number; email: number; phone: number };
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead title={`${t('registrations.title')}: ${booking.title}`} />

<div class="max-w-4xl space-y-6 p-4">
    <Heading level={1} title={t('registrations.title')} description={t('registrations.description')} />

    <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm" data-test="registrations-booking">
        <dt class="text-muted-foreground">{t('bookings.kind.event')}</dt>
        <dd>
            <Link href={show(booking.id)} class="inline-flex min-h-6 items-center font-medium underline underline-offset-4">{booking.title}</Link>
            <span class="text-muted-foreground">{formatDateTime(booking.start, formatting())}</span>
        </dd>
        <dt class="text-muted-foreground">{t('bookings.field.registration_deadline')}</dt>
        <dd>{deadline === null ? t('bookings.registration.no_deadline') : formatDateTime(deadline, formatting())}</dd>
        <dt class="text-muted-foreground">{t('bookings.field.registration_person')}</dt>
        <dd>{contact ?? t('bookings.registration.no_person')}</dd>
    </dl>

    <ul class="flex flex-wrap gap-x-6 gap-y-1 text-sm" data-test="registration-counts">
        {#each statuses as status (status)}
            <li>{t(`registrations.status.${status}`)}: <span class="font-medium" data-test={`registration-count-${status}`}>{counts[status] ?? 0}</span></li>
        {/each}
    </ul>

    {#if !readsContacts}
        <p class="text-sm text-muted-foreground" data-test="registrations-no-contacts">{t('registrations.contacts_hidden')}</p>
    {/if}

    {#if entries.length === 0}
        <p class="text-sm" data-test="registrations-empty">{t('registrations.empty')}</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="w-full text-sm" data-test="registrations">
                <thead>
                    <tr class="border-b text-left">
                        <th scope="col" class="py-2 pr-4 font-medium">{t('registrations.field.name')}</th>
                        {#if readsContacts}
                            <th scope="col" class="py-2 pr-4 font-medium">{t('registrations.field.email')}</th>
                            <th scope="col" class="py-2 pr-4 font-medium">{t('registrations.field.phone')}</th>
                        {/if}
                        <th scope="col" class="py-2 pr-4 font-medium">{t('registrations.field.recorded_at')}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{t('registrations.field.status')}</th>
                    </tr>
                </thead>
                <tbody>
                    {#each entries as entry (entry.id)}
                        <tr class="border-b align-top" data-test="registration-row">
                            <td class="py-2 pr-4">
                                {entry.name}
                                {#if entry.person !== null && entry.person !== entry.name}
                                    <span class="text-muted-foreground">({entry.person})</span>
                                {/if}
                            </td>
                            {#if readsContacts}
                                <td class="py-2 pr-4 break-all" data-test="registration-email">{entry.email ?? ''}</td>
                                <td class="py-2 pr-4" data-test="registration-phone">{entry.phone ?? ''}</td>
                            {/if}
                            <td class="py-2 pr-4">{formatDateTime(entry.recordedAt, formatting())}</td>
                            <td class="py-2 pr-4">
                                {#if mayChange}
                                    <Form {...RegistrationsController.status.form(entry.id)} options={{ preserveScroll: true }} class="flex flex-wrap items-center gap-2">
                                        {#snippet children({ processing })}
                                            <select
                                                name="status"
                                                class={field}
                                                value={entry.status}
                                                aria-label={t('registrations.status_of', { name: entry.name })}
                                                data-test="registration-status"
                                            >
                                                {#each statuses as status (status)}
                                                    <option value={status}>{t(`registrations.status.${status}`)}</option>
                                                {/each}
                                            </select>
                                            <Button type="submit" variant="outline" size="sm" disabled={processing}>{t('common.save')}</Button>
                                        {/snippet}
                                    </Form>
                                {:else}
                                    {t(`registrations.status.${entry.status}`)}
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    {#if mayRecord}
        <Form {...RegistrationsController.store.form(booking.id)} class="space-y-4" resetOnSuccess options={{ preserveScroll: true }}>
            {#snippet children({ errors, processing })}
                <h2 class="text-base font-medium">{t('registrations.record')}</h2>
                <div class="grid max-w-2xl gap-3 sm:grid-cols-2">
                    <div class="grid gap-1">
                        <Label for="registration-name">{t('registrations.field.name')}</Label>
                        <Input id="registration-name" name="contact_name" maxlength={limits.name} required data-test="registration-name" />
                        <InputError message={errors.contact_name} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="registration-person">{t('registrations.field.person')}</Label>
                        <select id="registration-person" name="person" class={field} data-test="registration-person">
                            <option value="">{t('registrations.no_person')}</option>
                            {#each people as person (person.id)}
                                <option value={String(person.id)}>{person.name}</option>
                            {/each}
                        </select>
                        <InputError message={errors.person} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="registration-email">{t('registrations.field.email')}</Label>
                        <Input id="registration-email" name="contact_email" type="email" maxlength={limits.email} data-test="registration-email-input" />
                        <InputError message={errors.contact_email} />
                    </div>
                    <div class="grid gap-1">
                        <Label for="registration-phone">{t('registrations.field.phone')}</Label>
                        <Input id="registration-phone" name="contact_phone" type="tel" maxlength={limits.phone} data-test="registration-phone-input" />
                        <InputError message={errors.contact_phone} />
                    </div>
                </div>
                <InputError message={errors.registration} />
                <Button type="submit" disabled={processing} data-test="record-registration">{t('registrations.record')}</Button>
            {/snippet}
        </Form>
    {:else if deadline !== null && deadline * 1000 < Date.now()}
        <p class="text-sm text-muted-foreground" data-test="registrations-closed">{t('registrations.closed')}</p>
    {/if}
</div>
