<script module lang="ts">
    import { edit } from '@/routes/tokens';

    export const layout = {
        breadcrumbs: [
            {
                title: 'settings.tokens.title',
                href: edit(),
            },
        ],
    };
</script>

<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import AccessTokensController from '@/actions/App/Adapters/Http/Settings/AccessTokensController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import { Button } from '@/components/ui/button';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { formatDateTime, formatting } from '@/lib/format';
    import { t } from '@/lib/i18n';

    type Token = {
        id: number;
        kind: 'feed' | 'personal_page' | 'machine' | 'info_monitor';
        label: string;
        createdAt: number;
        expiresAt: number;
        lastUsedAt: number | null;
        state: 'active' | 'expired' | 'revoked';
        uses: number;
        format: string | null;
    };

    type Issued = { id: number; value: string; url: string | null; expiresAt: number };

    let { tokens, issued }: { tokens: Token[]; issued: Issued | null } =
        $props();

    const tones = {
        active: 'success',
        expired: 'warning',
        revoked: 'neutral',
    } as const;

    function revoke(id: number): void {
        router.visit(AccessTokensController.destroy({ accessToken: id }), {
            preserveScroll: true,
        });
    }

    function rotate(id: number): void {
        router.visit(AccessTokensController.rotate({ accessToken: id }), {
            preserveScroll: true,
        });
    }
</script>

<AppHead title={t('settings.tokens.title')} />

<h1 class="sr-only">{t('settings.tokens.title')}</h1>

<div class="space-y-6">
    <Heading
        variant="small"
        title={t('settings.tokens.heading')}
        description={t('settings.tokens.description')}
    />

    {#if issued !== null}
        <div
            class="space-y-2 rounded-lg border border-border p-4 text-sm"
            role="status"
            data-test="issued-token"
        >
            <p class="font-medium">{t(issued.url === null ? 'settings.tokens.new_value' : 'feeds.new_address')}</p>
            <code class="block break-all rounded bg-muted p-2 font-mono" data-test="issued-value"
                >{issued.url ?? issued.value}</code
            >
            <p class="text-muted-foreground">
                {t('settings.tokens.new_value_once', {
                    expires: formatDateTime(issued.expiresAt, formatting()),
                })}
            </p>
        </div>
    {/if}

    {#if tokens.length === 0}
        <p class="text-sm text-muted-foreground">
            {t('settings.tokens.none')}
        </p>
    {:else}
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each tokens as token (token.id)}
                <li
                    class="flex flex-wrap items-center justify-between gap-4 p-4"
                    data-test="token"
                >
                    <div class="min-w-0 space-y-1 text-sm">
                        <p class="flex flex-wrap items-center gap-2 font-medium">
                            <span class="truncate">{token.label}</span>
                            <StatusBadge
                                label={t(`settings.tokens.state.${token.state}`)}
                                tone={tones[token.state]}
                            />
                        </p>
                        <p class="text-muted-foreground">
                            {t(`tokens.kind.${token.kind}`)}
                        </p>
                        {#if token.format !== null}
                            <p class="text-muted-foreground" data-test="token-format">{t(`feeds.format.${token.format}`)}</p>
                        {/if}
                        <p class="text-muted-foreground">
                            {t('settings.tokens.dates', {
                                created: formatDateTime(token.createdAt, formatting()),
                                expires: formatDateTime(token.expiresAt, formatting()),
                            })}
                        </p>
                        <p class="text-muted-foreground">
                            {token.lastUsedAt === null
                                ? t('settings.tokens.never_used')
                                : t('settings.tokens.last_used', {
                                      last: formatDateTime(token.lastUsedAt, formatting()),
                                  })}
                        </p>
                        <p class="text-muted-foreground" data-test="token-uses">
                            {t('settings.tokens.uses', { count: token.uses })}
                        </p>
                    </div>
                    {#if token.state === 'active'}
                        <div class="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                onclick={() => rotate(token.id)}
                                data-test="rotate-token"
                            >
                                {t('settings.tokens.rotate')}
                            </Button>
                            <Button
                                variant="destructive"
                                size="sm"
                                onclick={() => revoke(token.id)}
                                data-test="revoke-token"
                            >
                                {t('settings.tokens.revoke')}
                            </Button>
                        </div>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}
</div>
