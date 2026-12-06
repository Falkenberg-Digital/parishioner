<script module lang="ts">
    import { edit } from '@/routes/sessions';

    export const layout = {
        breadcrumbs: [
            {
                title: 'settings.sessions.title',
                href: edit(),
            },
        ],
    };
</script>

<script lang="ts">
    import { locale, t } from '@/lib/i18n';
    import { router } from '@inertiajs/svelte';
    import SessionsController from '@/actions/App/Adapters/Http/Settings/SessionsController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { formatInstant } from '@/lib/session';

    type Session = {
        handle: string;
        address: string | null;
        browser: string | null;
        startedAt: number | null;
        lastRequestAt: number;
        current: boolean;
    };

    let { sessions }: { sessions: Session[] } = $props();

    const others = $derived(sessions.filter((session) => !session.current));

    function end(handle: string): void {
        router.visit(SessionsController.destroy({ handle }), {
            preserveScroll: true,
        });
    }

    function endOthers(): void {
        router.visit(SessionsController.destroyOthers(), {
            preserveScroll: true,
        });
    }
</script>

<AppHead title={t('settings.sessions.title')} />

<h1 class="sr-only">{t('settings.sessions.title')}</h1>

<div class="space-y-6">
    <Heading
        variant="small"
        title={t('settings.sessions.heading')}
        description={t('settings.sessions.description')}
    />

    {#if sessions.length === 0}
        <p class="text-sm text-muted-foreground">
            {t('settings.sessions.none')}
        </p>
    {:else}
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each sessions as session (session.handle)}
                <li
                    class="flex flex-wrap items-center justify-between gap-4 p-4"
                    data-test="session"
                >
                    <div class="min-w-0 space-y-1 text-sm">
                        <p class="truncate font-medium">
                            {session.browser ??
                                t('settings.sessions.unknown_browser')}
                            {#if session.current}
                                <Badge variant="secondary" class="ml-2">
                                    {t('settings.sessions.current')}
                                </Badge>
                            {/if}
                        </p>
                        <p class="text-muted-foreground">
                            {t('settings.sessions.details', {
                                address:
                                    session.address ??
                                    t('settings.sessions.unknown_address'),
                                last: formatInstant(
                                    session.lastRequestAt,
                                    locale(),
                                ),
                            })}
                        </p>
                        {#if session.startedAt !== null}
                            <p class="text-muted-foreground">
                                {t('settings.sessions.started', {
                                    started: formatInstant(
                                        session.startedAt,
                                        locale(),
                                    ),
                                })}
                            </p>
                        {/if}
                    </div>
                    {#if !session.current}
                        <Button
                            variant="outline"
                            size="sm"
                            onclick={() => end(session.handle)}
                        >
                            {t('settings.sessions.end')}
                        </Button>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}

    {#if others.length > 0}
        <Button
            variant="destructive"
            onclick={endOthers}
            data-test="end-other-sessions"
        >
            {t('settings.sessions.end_others')}
        </Button>
    {/if}
</div>
