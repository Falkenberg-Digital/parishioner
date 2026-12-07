<script lang="ts">
    // The search field of every page (FR-SRC-024, ADR-0082 item 1): submitting it opens the quick
    // search with the text, and the key "/" moves the focus into it from anywhere but a field.
    import { page, router } from '@inertiajs/svelte';
    import { Search } from '@/components/ui/icon';
    import { Input } from '@/components/ui/input';
    import { t } from '@/lib/i18n';
    import { quickQuery, typing } from '@/lib/quick';
    import { joined } from '@/lib/results';
    import { index } from '@/routes/search';

    // On the page of a search the field holds its text, again after every visit.
    const searched = $derived((page.props as { search?: { q?: unknown } }).search?.q);
    let text = $state('');
    $effect.pre(() => {
        text = typeof searched === 'string' ? searched : '';
    });

    function run(event: SubmitEvent) {
        event.preventDefault();
        router.visit(joined(index().url, quickQuery({ q: text, kind: '', page: 1, filters: {} })));
    }

    function shortcut(event: KeyboardEvent) {
        if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey && !typing(event.target)) {
            event.preventDefault();
            document.getElementById('quick-search-text')?.focus();
        }
    }
</script>

<svelte:window onkeydown={shortcut} />

<form role="search" class="relative min-w-40 flex-1 sm:max-w-md" onsubmit={run} data-test="quick-search">
    <label for="quick-search-text" class="sr-only">{t('quick.field.label')}</label>
    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
    <Input
        id="quick-search-text"
        type="search"
        name="q"
        maxlength={200}
        autocomplete="off"
        placeholder={t('quick.field.placeholder')}
        aria-keyshortcuts="/"
        class="pl-8"
        bind:value={text}
        data-test="quick-search-text"
    />
</form>
