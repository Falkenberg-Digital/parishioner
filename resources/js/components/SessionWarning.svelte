<script lang="ts">
    // Warns before the signed-in session ends and lets the user extend it (NFR-A11Y-014, ADR-0033 item 4).
    import { page, router } from '@inertiajs/svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { t } from '@/lib/i18n';
    import { formatRemaining, sessionWarning } from '@/lib/session';

    const deadlines = $derived(page.props.session ?? null);
    // How far the browser's clock is ahead of the server's, measured when the deadlines arrived.
    const skew = $derived(deadlines ? Date.now() / 1000 - deadlines.now : 0);
    let clock = $state(Date.now() / 1000);
    let dismissedFor = $state<number | null>(null);
    let ended = $state(false);

    $effect(() => {
        const timer = setInterval(() => (clock = Date.now() / 1000), 1000);

        return () => clearInterval(timer);
    });

    const warning = $derived(sessionWarning(deadlines, clock - skew));
    const open = $derived(
        warning !== null &&
            warning.due &&
            dismissedFor !== deadlines?.lifetimeEndsAt,
    );

    $effect(() => {
        if (warning !== null && warning.remaining === 0 && !ended) {
            // The server ends the session and sends the browser to the sign-in.
            ended = true;
            router.reload();
        }
    });

    function stay(): void {
        router.reload({ only: ['session'] });
    }
</script>

{#if warning}
    <Dialog
        open={open}
        onOpenChange={(value: boolean) => {
            // Closing the warning counts as being here: an idle session is extended.
            if (!value && warning) {
                if (warning.extendable) {
                    stay();
                } else {
                    dismissedFor = deadlines?.lifetimeEndsAt ?? null;
                }
            }
        }}
    >
        <DialogContent class="sm:max-w-md">
            <DialogTitle>{t('session_warning.title')}</DialogTitle>
            <DialogDescription>
                {warning.extendable
                    ? t('session_warning.idle', {
                          time: formatRemaining(warning.remaining),
                      })
                    : t('session_warning.lifetime', {
                          time: formatRemaining(warning.remaining),
                      })}
            </DialogDescription>
            <DialogFooter>
                {#if warning.extendable}
                    <Button onclick={stay} data-test="session-stay">
                        {t('session_warning.stay')}
                    </Button>
                {:else}
                    <!-- Closing goes through the dialog, which then returns focus (ADR-0041 item 5). -->
                    <DialogClose asChild>
                        {#snippet children(props)}
                            <Button {...props} variant="secondary">
                                {t('common.close')}
                            </Button>
                        {/snippet}
                    </DialogClose>
                {/if}
            </DialogFooter>
        </DialogContent>
    </Dialog>
{/if}
