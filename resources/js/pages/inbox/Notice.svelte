<script module lang="ts">
    import { index } from '@/routes/inbox';

    export const layout = {
        breadcrumbs: [{ title: 'notices.inbox', href: index() }],
    };
</script>

<script lang="ts">
    // One change notice (FR-NTF-003, FR-NTF-014, FR-NTF-015, FR-NTF-023, ADR-0096 items 4 and 7):
    // viewing it marks it read. It names the changed values the account may read and links to the
    // booking, or says the booking is not available.
    import { Form, Link } from '@inertiajs/svelte';
    import InboxController from '@/actions/App/Adapters/Http/Notices/InboxController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';
    import type { NoticeEntry } from '@/lib/notices';
    import { show as booking } from '@/routes/bookings';

    let {
        booking: bookingId,
        title,
        notice,
    }: {
        booking: number;
        title: string | null;
        notice: NoticeEntry;
    } = $props();
</script>

<AppHead title={notice.summary} />

<div class="space-y-6 px-4 py-6">
    <Heading level={1} title={notice.summary} description={`${notice.at} · ${t('notices.read')}`} />

    {#if title === null}
        <p class="text-sm" data-test="notice-unavailable">{t('notices.unavailable')}</p>
    {:else}
        <p class="text-sm">
            <Link href={booking(bookingId)} class="inline-flex min-h-6 items-center underline underline-offset-4" data-test="notice-booking">{t('notices.open_booking', { title })}</Link>
        </p>
        {#if notice.lines.length > 0}
            <ul class="list-disc space-y-1 pl-5 text-sm" data-test="notice-lines">
                {#each notice.lines as line, position (position)}
                    <li>{line}</li>
                {/each}
            </ul>
        {/if}
    {/if}

    <div class="flex flex-wrap gap-2">
        <Button variant="outline" asChild>
            {#snippet children(props)}<Link href={index()} class={props.class}>{t('notices.back')}</Link>{/snippet}
        </Button>
        <Form {...InboxController.destroy.form(notice.id)}>
            {#snippet children({ processing })}
                <Button type="submit" variant="destructive" disabled={processing} data-test="delete-notice">{t('notices.delete')}</Button>
            {/snippet}
        </Form>
    </div>
</div>
