import { fireEvent, render, waitFor } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import RichTextEditor from './RichTextEditor.svelte';

/** Selects the characters of the editor's text node from start to end. */
function select(node: Node, start: number, end: number): void {
    (
        node.parentElement?.closest('[contenteditable]') as HTMLElement | null
    )?.focus();
    const range = document.createRange();
    range.setStart(node, start);
    range.setEnd(node, end);
    window.getSelection()?.removeAllRanges();
    window.getSelection()?.addRange(range);
    document.dispatchEvent(new Event('selectionchange'));
}

const hidden = (container: HTMLElement): string =>
    (container.querySelector('input[type="hidden"]') as HTMLInputElement).value;

async function editor(value = '') {
    const view = render(RichTextEditor, {
        props: {
            id: 'text',
            name: 'blocks[0][text]',
            value,
            labelledBy: 'text-label',
        },
    });
    view.container.prepend(
        Object.assign(document.createElement('span'), {
            id: 'text-label',
            textContent: 'Text of the paragraph',
        }),
    );
    await waitFor(() =>
        expect(view.getByRole('button', { name: 'Bold' })).toBeTruthy(),
    );

    return view;
}

describe('RichTextEditor', () => {
    it('@FR-PUB-020 sends the stored text and offers headings, emphasis, lists and links', async () => {
        const { container, getByRole } = await editor(
            '<p>Alle sind eingeladen.</p>',
        );

        expect(hidden(container)).toBe('<p>Alle sind eingeladen.</p>');
        expect(
            getByRole('textbox', {
                name: 'Text of the paragraph',
            }).getAttribute('id'),
        ).toBe('text');
        const toolbar = getByRole('toolbar', { name: 'Text formatting' });
        expect(
            [...toolbar.querySelectorAll('button')].map(
                (button) => button.textContent,
            ),
        ).toEqual([
            'Heading',
            'Subheading',
            'Minor heading',
            'Bold',
            'Italic',
            'Bulleted list',
            'Numbered list',
            'Link',
        ]);
        await expectNoAxeViolations(container);
    });

    it('@FR-PUB-020 formats the text with the toolbar and keeps the hidden field in step', async () => {
        const { container, getByRole } = await editor('<p>Programm</p>');

        for (const [label, element] of [
            ['Heading', 'h2'],
            ['Subheading', 'h3'],
            ['Minor heading', 'h4'],
        ] as const) {
            await fireEvent.click(getByRole('button', { name: label }));
            expect(hidden(container)).toMatch(
                new RegExp(`^<${element}>Programm</${element}>`),
            );
            expect(
                getByRole('button', { name: label }).getAttribute(
                    'aria-pressed',
                ),
            ).toBe('true');
        }
        await fireEvent.click(getByRole('button', { name: 'Minor heading' }));
        expect(hidden(container).startsWith('<p>Programm</p>')).toBe(true);

        await fireEvent.click(getByRole('button', { name: 'Bulleted list' }));
        expect(
            hidden(container).startsWith('<ul><li><p>Programm</p></li></ul>'),
        ).toBe(true);
        await fireEvent.click(getByRole('button', { name: 'Numbered list' }));
        expect(
            hidden(container).startsWith('<ol><li><p>Programm</p></li></ol>'),
        ).toBe(true);
        await fireEvent.click(getByRole('button', { name: 'Numbered list' }));
        expect(hidden(container).startsWith('<p>Programm</p>')).toBe(true);
    });

    it('@FR-PUB-020 sets, changes and removes a link', async () => {
        const { container, getByRole, getByLabelText, queryByLabelText } =
            await editor('<p><a href="https://example.ch">Pfarrei</a></p>');
        const text = getByRole('textbox', { name: 'Text of the paragraph' });

        // Put the cursor into the link.
        select(text.querySelector('a')!.firstChild!, 2, 2);

        await fireEvent.click(getByRole('button', { name: 'Link' }));
        const address = getByLabelText(
            'Address of the link (empty removes it)',
        ) as HTMLInputElement;
        await fireEvent.input(address, {
            target: { value: 'https://pfarrei.ch' },
        });
        await fireEvent.keyDown(address, { key: 'Enter' });
        expect(
            queryByLabelText('Address of the link (empty removes it)'),
        ).toBeNull();
        expect(hidden(container)).toContain('href="https://pfarrei.ch"');

        await fireEvent.click(getByRole('button', { name: 'Link' }));
        await fireEvent.click(getByRole('button', { name: 'Cancel' }));
        expect(
            queryByLabelText('Address of the link (empty removes it)'),
        ).toBeNull();

        await fireEvent.click(getByRole('button', { name: 'Link' }));
        await fireEvent.input(
            getByLabelText('Address of the link (empty removes it)'),
            { target: { value: ' ' } },
        );
        await fireEvent.keyDown(
            getByLabelText('Address of the link (empty removes it)'),
            { key: 'a' },
        );
        await fireEvent.click(getByRole('button', { name: 'Apply' }));
        expect(hidden(container).startsWith('<p>Pfarrei</p>')).toBe(true);
    });

    it('@FR-PUB-020 makes the chosen text bold and italic', async () => {
        const { container, getByRole } = await editor('<p>x</p>');
        select(
            getByRole('textbox', {
                name: 'Text of the paragraph',
            }).querySelector('p')!.firstChild!,
            0,
            1,
        );
        await fireEvent.click(getByRole('button', { name: 'Bold' }));
        expect(hidden(container)).toBe('<p><strong>x</strong></p>');
        await fireEvent.click(getByRole('button', { name: 'Italic' }));
        expect(hidden(container)).toBe('<p><strong><em>x</em></strong></p>');
    });

    it('@FR-PUB-020 sends an empty text as nothing', async () => {
        const { container } = await editor();

        expect(hidden(container)).toBe('');
    });
});
