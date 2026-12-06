<script lang="ts">
    // Move one place up or down, deactivate or reactivate: the same for every kind of resource
    // (ADR-0047 items 9 and 10).
    import { Form } from '@inertiajs/svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';
    import type { RouteFormDefinition } from '@/wayfinder';

    let {
        name,
        position,
        count,
        active,
        move,
        activate = null,
    }: {
        /** What the entry is called, for the labels of the move buttons. */
        name: string;
        position: number;
        count: number;
        active: boolean;
        move: RouteFormDefinition<'post'>;
        /** Absent for an entry that cannot be deactivated, such as the equipment group. */
        activate?: RouteFormDefinition<'post'> | null;
    } = $props();
</script>

<div class="flex flex-wrap gap-2">
    <Form {...move} options={{ preserveScroll: true }}>
        <input type="hidden" name="step" value="-1" />
        <Button
            type="submit"
            variant="ghost"
            size="sm"
            disabled={position === 0}
            aria-label={t('resources.move_up', { name })}
        >
            {t('resources.up')}
        </Button>
    </Form>
    <Form {...move} options={{ preserveScroll: true }}>
        <input type="hidden" name="step" value="1" />
        <Button
            type="submit"
            variant="ghost"
            size="sm"
            disabled={position === count - 1}
            aria-label={t('resources.move_down', { name })}
        >
            {t('resources.down')}
        </Button>
    </Form>
    {#if activate !== null}
        <Form {...activate} options={{ preserveScroll: true }}>
            {#snippet children({ errors, processing })}
                <input type="hidden" name="active" value={active ? '0' : '1'} />
                <Button
                    type="submit"
                    variant="outline"
                    size="sm"
                    disabled={processing}
                    aria-label={active
                        ? t('resources.deactivate_named', { name })
                        : t('resources.reactivate_named', { name })}
                >
                    {active ? t('resources.deactivate') : t('resources.reactivate')}
                </Button>
                <InputError message={errors.active} />
            {/snippet}
        </Form>
    {/if}
</div>
