<script module lang="ts">
    import { index } from '@/routes/lists';

    export const layout = {
        breadcrumbs: [{ title: 'lists.title', href: index() }],
    };
</script>

<script lang="ts">
    // A list that does not exist and a list the reader may not see look the same (ADR-0079 item 2).
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { t } from '@/lib/i18n';
</script>

<AppHead title={t('lists.unavailable.title')} />

<div class="max-w-3xl space-y-4 p-4" data-test="list-unavailable">
    <Heading level={1} title={t('lists.unavailable.title')} description={t('lists.unavailable.text')} />
    <TextLink href={index()}>{t('lists.unavailable.back')}</TextLink>
</div>
