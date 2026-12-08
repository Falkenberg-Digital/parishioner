<script module lang="ts">
    import { index } from '@/routes/people';

    export const layout = {
        breadcrumbs: [{ title: 'directory.title', href: index() }],
    };
</script>

<script lang="ts">
    // The person card (FR-DIR-021): what the reader may see of one person, and the way back to where
    // it was opened. Contact details and the history appear only for who may read them (ADR-0092).
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { phonesOf, telLink, type DirectoryRow } from '@/lib/directory';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';
    import { archive, edit } from '@/routes/people';

    type Card = DirectoryRow & {
        profession: string | null;
        history: { createdBy: string | null; createdAt: number; changedBy: string | null; changedAt: number } | null;
    };

    let { person, mayMaintain, back }: { person: Card; mayMaintain: boolean; back: string | null } = $props();

    const format = formatting();
    const flags = $derived(
        (['listInternally', 'listPublicly', 'showOnWebsite'] as const).map((flag) => ({
            flag,
            label: t(`directory.flag.${flag.replace(/[A-Z]/g, (letter) => `_${letter.toLowerCase()}`)}`),
            on: person.visibility[flag],
        })),
    );

    function setArchived(archived: boolean): void {
        router.put(archive(person.id).url, { archived: archived ? '1' : '0' }, { preserveScroll: true });
    }
</script>

<AppHead title={person.name} />

<div class="max-w-3xl space-y-6 p-4" data-test="person-card">
    {#if back !== null}
        <Link href={back} class="inline-flex min-h-6 items-center text-sm underline underline-offset-4" data-test="way-back">{t('common.back')}</Link>
    {/if}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <Heading level={1} title={person.name} description={person.function ?? ''} />
        <div class="flex flex-wrap items-center gap-2">
            {#if person.archived}
                <StatusBadge label={t('directory.archived_badge')} tone="neutral" />
            {/if}
            {#if mayMaintain}
                <Button variant="outline" asChild>
                    {#snippet children(props)}<Link href={edit(person.id).url} class={props.class} data-test="edit-person">{t('common.edit')}</Link>{/snippet}
                </Button>
                <Button type="button" variant="outline" onclick={() => setArchived(!person.archived)} data-test="archive-person">
                    {t(person.archived ? 'directory.restore' : 'directory.archive')}
                </Button>
            {/if}
        </div>
    </div>

    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-[12rem_1fr]">
        <dt class="text-sm text-muted-foreground">{t('directory.column.number')}</dt>
        <dd>{person.number}</dd>
        {#if person.abbreviation !== null}
            <dt class="text-sm text-muted-foreground">{t('directory.column.abbreviation')}</dt>
            <dd>{person.abbreviation}</dd>
        {/if}
        {#if person.colourTag !== null}
            <dt class="text-sm text-muted-foreground">{t('directory.field.colour_tag')}</dt>
            <dd><ValueMarker token={person.colourTag} label={t('directory.colour', { number: person.colourTag })} /></dd>
        {/if}
        {#if person.profession !== null}
            <dt class="text-sm text-muted-foreground">{t('directory.field.profession')}</dt>
            <dd>{person.profession}</dd>
        {/if}
        <dt class="text-sm text-muted-foreground">{t('directory.column.groups')}</dt>
        <dd data-test="person-groups">{person.groups.length === 0 ? t('directory.no_groups') : person.groups.join(', ')}</dd>
        <dt class="text-sm text-muted-foreground">{t('directory.column.visibility')}</dt>
        <dd>
            <ul class="text-sm">
                {#each flags as entry (entry.flag)}
                    <li>{entry.label}: {t(entry.on ? 'common.yes' : 'common.no')}</li>
                {/each}
            </ul>
        </dd>
    </dl>

    {#if person.contact !== null}
        <section class="space-y-3" aria-labelledby="contact-heading" data-test="person-contact">
            <h2 id="contact-heading" class="text-base font-medium">{t('directory.contact')}</h2>
            <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-[12rem_1fr]">
                {#each phonesOf(person.contact) as phone (phone.kind)}
                    <dt class="text-sm text-muted-foreground">{t(`directory.phone.${phone.kind}`)}</dt>
                    <dd><a href={telLink(phone.number)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{phone.number}</a></dd>
                {/each}
                {#each person.contact.emails as email, position (email)}
                    <dt class="text-sm text-muted-foreground">{t('directory.email_number', { number: position + 1 })}</dt>
                    <dd><a href={`mailto:${email}`} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{email}</a></dd>
                {/each}
            </dl>
            {#if phonesOf(person.contact).length === 0 && person.contact.emails.length === 0}
                <p class="text-sm text-muted-foreground">{t('directory.no_contact')}</p>
            {/if}
        </section>
    {/if}

    {#if person.history !== null}
        <section class="space-y-1 text-sm text-muted-foreground" data-test="person-history">
            <h2 class="sr-only">{t('directory.history')}</h2>
            <p>{t('directory.created', { at: formatDateTime(person.history.createdAt, format), by: person.history.createdBy ?? t('directory.unknown_account') })}</p>
            <p>{t('directory.changed', { at: formatDateTime(person.history.changedAt, format), by: person.history.changedBy ?? t('directory.unknown_account') })}</p>
        </section>
    {/if}
</div>
