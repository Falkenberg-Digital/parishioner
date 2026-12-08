<script lang="ts">
    // The rich text of a paragraph block (FR-PUB-020, ADR-0099 item 10): headings of levels 2 to 4,
    // bold, italic, bulleted and numbered lists and links, nothing else. The text is sent as HTML in a
    // hidden field; the server sanitises it to exactly these elements whatever arrives.
    import { Editor } from '@tiptap/core';
    import StarterKit from '@tiptap/starter-kit';
    import { onDestroy, onMount } from 'svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/lib/i18n';

    let {
        id,
        name,
        value = '',
        labelledBy,
    }: { id: string; name: string; value?: string; labelledBy: string } = $props();

    let element = $state<HTMLDivElement | null>(null);
    let editor = $state<Editor | null>(null);
    let html = $state('');
    let revision = $state(0);
    let linking = $state(false);
    let address = $state('');

    onMount(() => {
        html = value;
        editor = new Editor({
            element,
            content: value,
            extensions: [
                StarterKit.configure({
                    heading: { levels: [2, 3, 4] },
                    blockquote: false,
                    code: false,
                    codeBlock: false,
                    strike: false,
                    underline: false,
                    horizontalRule: false,
                    link: { openOnClick: false, autolink: true, defaultProtocol: 'https', protocols: ['mailto'] },
                }),
            ],
            editorProps: {
                attributes: {
                    id,
                    role: 'textbox',
                    'aria-multiline': 'true',
                    'aria-labelledby': labelledBy,
                    class: 'prose-post min-h-32 rounded-b-md border border-input bg-background px-3 py-2 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    'data-test': 'rich-text',
                },
            },
            onUpdate: ({ editor: changed }) => {
                html = changed.isEmpty ? '' : changed.getHTML();
            },
            onTransaction: () => {
                revision += 1;
            },
        });
    });

    onDestroy(() => editor?.destroy());

    type Action = { label: string; active: () => boolean; run: () => void };

    const actions = $derived.by((): Action[] => {
        void revision;
        const chain = () => editor!.chain().focus();

        return editor === null
            ? []
            : [
                  { label: 'posts.editor.heading2', active: () => editor!.isActive('heading', { level: 2 }), run: () => chain().toggleHeading({ level: 2 }).run() },
                  { label: 'posts.editor.heading3', active: () => editor!.isActive('heading', { level: 3 }), run: () => chain().toggleHeading({ level: 3 }).run() },
                  { label: 'posts.editor.heading4', active: () => editor!.isActive('heading', { level: 4 }), run: () => chain().toggleHeading({ level: 4 }).run() },
                  { label: 'posts.editor.bold', active: () => editor!.isActive('bold'), run: () => chain().toggleBold().run() },
                  { label: 'posts.editor.italic', active: () => editor!.isActive('italic'), run: () => chain().toggleItalic().run() },
                  { label: 'posts.editor.bullets', active: () => editor!.isActive('bulletList'), run: () => chain().toggleBulletList().run() },
                  { label: 'posts.editor.numbers', active: () => editor!.isActive('orderedList'), run: () => chain().toggleOrderedList().run() },
              ];
    });

    function openLink(): void {
        address = (editor?.getAttributes('link').href as string | undefined) ?? '';
        linking = true;
    }

    function applyLink(): void {
        const target = address.trim();
        const chain = editor?.chain().focus().extendMarkRange('link');
        if (target === '') {
            chain?.unsetLink().run();
        } else {
            chain?.setLink({ href: target }).run();
        }
        linking = false;
    }
</script>

<div>
    <input type="hidden" {name} value={html} />
    <div class="flex flex-wrap gap-1 rounded-t-md border border-b-0 border-input bg-muted/40 p-1" role="toolbar" aria-label={t('posts.editor.toolbar')} aria-controls={id}>
        {#each actions as action (action.label)}
            <Button type="button" size="sm" variant={action.active() ? 'secondary' : 'ghost'} aria-pressed={action.active()} onclick={action.run}>{t(action.label)}</Button>
        {/each}
        {#if editor !== null}
            <Button type="button" size="sm" variant={editor.isActive('link') ? 'secondary' : 'ghost'} aria-pressed={editor.isActive('link')} aria-expanded={linking} onclick={openLink}>{t('posts.editor.link')}</Button>
        {/if}
    </div>
    {#if linking}
        <div class="flex flex-wrap items-center gap-2 border border-b-0 border-input p-2">
            <label for={`${id}-link`} class="text-sm">{t('posts.editor.link_address')}</label>
            <Input
                id={`${id}-link`}
                type="text"
                inputmode="url"
                class="max-w-sm"
                bind:value={address}
                onkeydown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        applyLink();
                    }
                }}
            />
            <Button type="button" size="sm" onclick={applyLink}>{t('posts.editor.link_apply')}</Button>
            <Button type="button" size="sm" variant="ghost" onclick={() => (linking = false)}>{t('common.cancel')}</Button>
        </div>
    {/if}
    <div bind:this={element}></div>
</div>
