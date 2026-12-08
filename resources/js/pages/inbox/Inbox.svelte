<script module lang="ts">
    import { index } from '@/routes/inbox';

    export const layout = {
        breadcrumbs: [{ title: 'notices.inbox', href: index() }],
    };
</script>

<script lang="ts">
    // The message inbox (FR-NTF-012 to FR-NTF-016, FR-NTF-020, FR-NTF-023, FR-NTF-024, ADR-0096
    // item 7): the account's notices grouped by booking, newest first, the read state and the count
    // as text. A booking the account may no longer read is named as not available.
    import { Form, Link } from '@inertiajs/svelte';
    import InboxController from '@/actions/App/Adapters/Http/Notices/InboxController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { t, tc } from '@/lib/i18n';
    import type { NoticeGroup } from '@/lib/notices';
    import { show as booking } from '@/routes/bookings';
    import { show } from '@/routes/inbox';

    let {
        groups,
        unread,
        rebuildDays,
    }: {
        groups: NoticeGroup[];
        unread: number;
        rebuildDays: number;
    } = $props();
</script>

<AppHead title={t('notices.inbox')} />

<div class="space-y-6 px-4 py-6">
    <Heading level={1} title={t('notices.inbox')} description={unread > 0 ? tc('notices.unread_count', unread, { count: String(unread) }) : t('notices.none_unread')} />

    {#if groups.length === 0}
        <p class="text-sm text-muted-foreground" data-test="inbox-empty">{t('notices.empty_inbox')}</p>
    {/if}

    {#each groups as group (group.booking)}
        <section class="space-y-3 rounded-lg border border-border p-4" aria-labelledby={`booking-${group.booking}`} data-test="notice-group">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id={`booking-${group.booking}`} class="text-base font-medium">
                    {#if group.title === null}
                        {t('notices.unavailable')}
                    {:else}
                        <Link href={booking(group.booking)} class="inline-flex min-h-6 items-center underline underline-offset-4">{group.title}</Link>
                    {/if}
                </h2>
                <Form {...InboxController.destroyBooking.form(group.booking)} options={{ preserveScroll: true }}>
                    {#snippet children({ processing })}
                        <Button type="submit" variant="outline" size="sm" disabled={processing} data-test="delete-booking-notices">
                            {t('notices.delete_booking')}
                        </Button>
                    {/snippet}
                </Form>
            </div>
            <ul class="space-y-2">
                {#each group.notices as notice (notice.id)}
                    <li class="text-sm" data-test="notice">
                        <Link href={show(notice.id)} class={notice.read ? 'inline-flex min-h-6 items-center underline underline-offset-4' : 'inline-flex min-h-6 items-center font-semibold underline underline-offset-4'}>
                            {notice.summary}
                        </Link>
                        <span class="text-muted-foreground">· {notice.at} · <span data-test="notice-state">{t(notice.read ? 'notices.read' : 'notices.unread')}</span></span>
                    </li>
                {/each}
            </ul>
        </section>
    {/each}

    <Form {...InboxController.rebuild.form()} class="space-y-2" options={{ preserveScroll: true }}>
        {#snippet children({ processing })}
            <h2 class="text-base font-medium">{t('notices.rebuild')}</h2>
            <p class="text-sm text-muted-foreground">{t('notices.rebuild_hint', { days: String(rebuildDays) })}</p>
            <Button type="submit" variant="outline" disabled={processing} data-test="rebuild-notices">{t('notices.rebuild')}</Button>
        {/snippet}
    </Form>
</div>
