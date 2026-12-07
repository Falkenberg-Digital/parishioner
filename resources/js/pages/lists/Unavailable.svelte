<script module lang="ts">
    import { index } from '@/routes/lists';
    import { destroy as removeLight } from '@/routes/lists/light';

    export const layout = {
        breadcrumbs: [{ title: 'lists.title', href: index() }],
    };
</script>

<script lang="ts">
    // A list that does not exist and a list the reader may not see look the same (ADR-0079 item 2).
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';

    let {
        light = null,
    }: {
        /** The list the reader still has a traffic light on (ADR-0083 item 10). */
        light?: number | null;
    } = $props();
</script>

<AppHead title={t('lists.unavailable.title')} />

<div class="max-w-3xl space-y-4 p-4" data-test="list-unavailable">
    <Heading level={1} title={t('lists.unavailable.title')} description={t('lists.unavailable.text')} />
    {#if light !== null}
        <div>
            <Button type="button" variant="outline" onclick={() => router.delete(removeLight(light).url)} data-test="remove-light">
                {t('lists.light.unavailable.remove')}
            </Button>
        </div>
    {/if}
    <TextLink href={index()}>{t('lists.unavailable.back')}</TextLink>
</div>
