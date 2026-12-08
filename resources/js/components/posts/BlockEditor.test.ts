import { fireEvent, render } from '@testing-library/svelte';
import { describe, expect, it, vi } from 'vitest';
import type { BlockEntry, BlockType, StoredBlock } from '@/lib/posts';
import { expectNoAxeViolations } from '@/test/axe';
import BlockEditor from './BlockEditor.svelte';

const limits = {
    credit: 200,
    label: 200,
    reference: 300,
    rawHtml: 50000,
    gallery: 2,
};

const stored = (
    type: BlockType,
    more: Partial<StoredBlock> = {},
): StoredBlock => ({
    id: 41,
    type,
    text: null,
    html: null,
    file: null,
    credit: null,
    placement: null,
    label: null,
    video: null,
    map: null,
    gallery: [],
    ...more,
});

const value = (container: HTMLElement, name: string): string | null =>
    (
        container.querySelector(`[name="${name}"]`) as
            | HTMLInputElement
            | HTMLTextAreaElement
            | HTMLSelectElement
            | null
    )?.value ?? null;

function editor(
    entry: Partial<BlockEntry> & { type: BlockType },
    more: Record<string, unknown> = {},
) {
    const handlers = { onmove: vi.fn(), onremove: vi.fn(), ongallery: vi.fn() };
    const list = document.createElement('ol');
    document.body.append(list);
    const view = render(BlockEditor, {
        target: list,
        props: {
            entry: { key: 5, stored: null, gallery: [], ...entry },
            index: 1,
            count: 3,
            rawHtml: true,
            placements: ['large', 'inline'],
            limits,
            ...handlers,
            ...more,
        },
    });

    return { ...view, ...handlers, list };
}

describe('BlockEditor', () => {
    it('@FR-PUB-027 moves a block up or down and removes it, and a block at an end cannot move past it', async () => {
        const { getByRole, onmove, onremove, container } = editor({
            type: 'video',
            stored: stored('video', { text: 'https://vimeo.com/1' }),
        });

        expect(getByRole('heading', { name: 'Block 2: Video' })).toBeTruthy();
        await fireEvent.click(getByRole('button', { name: 'Move block 2 up' }));
        await fireEvent.click(
            getByRole('button', { name: 'Move block 2 down' }),
        );
        await fireEvent.click(getByRole('button', { name: 'Remove block 2' }));
        expect(onmove.mock.calls).toEqual([[-1], [1]]);
        expect(onremove).toHaveBeenCalledOnce();
        expect([
            value(container, 'blocks[1][type]'),
            value(container, 'blocks[1][id]'),
            value(container, 'blocks[1][text]'),
        ]).toEqual(['video', '41', 'https://vimeo.com/1']);
        await expectNoAxeViolations(container);

        const first = editor({ type: 'map' }, { index: 0, count: 1 });
        expect(
            (
                first.getAllByRole('button', {
                    name: 'Move block 1 up',
                })[0] as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            (
                first.getAllByRole('button', {
                    name: 'Move block 1 down',
                })[0] as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });

    it('@FR-PUB-021 offers an image with its source credit and placement, and a stored one as the current picture', async () => {
        const { container, getByRole } = editor({
            type: 'image',
            stored: stored('image', {
                file: {
                    id: 3,
                    name: 'a.jpg',
                    bytes: 10,
                    url: '/posts/1/files/3',
                    width: 4,
                    height: 3,
                },
                credit: 'Foto: Eva',
                placement: 'inline',
            }),
        });

        expect(
            getByRole('img', {
                name: 'Current image of the post',
            }).getAttribute('src'),
        ).toBe('/posts/1/files/3');
        expect(value(container, 'blocks[1][credit]')).toBe('Foto: Eva');
        expect(value(container, 'blocks[1][placement]')).toBe('inline');
        expect(
            container.querySelector('input[type="file"]')?.getAttribute('name'),
        ).toBe('blocks[1][image]');
        await expectNoAxeViolations(container);

        const fresh = editor({ type: 'image' });
        expect(value(fresh.container, 'blocks[1][placement]')).toBe('large');
        expect(fresh.container.textContent).toContain('Choose an image');
    });

    it('@FR-PUB-022 offers a file with its link text and shows a stored file', async () => {
        const { container, getByRole } = editor({
            type: 'file',
            stored: stored('file', {
                file: {
                    id: 3,
                    name: 'plan.pdf',
                    bytes: 10,
                    url: '/posts/1/files/3',
                    width: null,
                    height: null,
                },
                label: 'Plan',
            }),
        });

        expect(getByRole('link', { name: 'plan.pdf' })).toBeTruthy();
        expect(value(container, 'blocks[1][label]')).toBe('Plan');
        expect(container.textContent).toContain('Replace the file');
        await expectNoAxeViolations(container);

        expect(editor({ type: 'file' }).container.textContent).not.toContain(
            'Replace the file',
        );
    });

    it('@FR-PUB-023 @FR-PUB-024 offers the address of a video or a map and says what the map found', async () => {
        const map = editor({
            type: 'map',
            stored: stored('map', {
                text: 'Kirchweg 1',
                map: {
                    address: 'Kirchweg 1, 5608 Stetten',
                    latitude: 47,
                    longitude: 8,
                },
            }),
        });
        expect(value(map.container, 'blocks[1][text]')).toBe('Kirchweg 1');
        expect(map.container.textContent).toContain(
            'Found: Kirchweg 1, 5608 Stetten',
        );
        await expectNoAxeViolations(map.container);

        expect(editor({ type: 'map' }).container.textContent).toContain(
            'Swiss federal map',
        );
    });

    it('@FR-PUB-026 lets an administrator write raw HTML, and shows a stored one locked to anyone else', async () => {
        const free = editor({
            type: 'raw_html',
            stored: stored('raw_html', { html: '<p>Code</p>' }),
        });
        expect(value(free.container, 'blocks[1][text]')).toBe('<p>Code</p>');
        expect(
            free.container.querySelector('iframe')?.getAttribute('sandbox'),
        ).toBe('');

        const locked = editor(
            {
                type: 'raw_html',
                stored: stored('raw_html', { html: '<p>Code</p>' }),
            },
            { rawHtml: false },
        );
        expect(value(locked.container, 'blocks[1][text]')).toBeNull();
        expect(
            locked.queryByRole('button', { name: 'Remove block 2' }),
        ).toBeNull();
        expect(locked.container.textContent).toContain('Only an administrator');
        expect(value(locked.container, 'blocks[1][id]')).toBe('41');

        const empty = editor({ type: 'raw_html' });
        expect(empty.container.querySelector('iframe')).toBeNull();
    });

    it('@FR-PUB-020 holds a paragraph in the rich text editor', () => {
        const { container } = editor({
            type: 'paragraph',
            stored: stored('paragraph', { html: '<p>Hallo</p>' }),
        });

        expect(value(container, 'blocks[1][text]')).toBe('<p>Hallo</p>');
    });

    it('@FR-PUB-025 adds, orders and removes the images of a gallery up to its limit', async () => {
        const gallery = [
            { key: 1, file: 9, url: '/posts/1/files/9', credit: 'Foto: Ida' },
            { key: 2, file: null, url: null, credit: '' },
        ];
        const { container, getByRole, queryByText, ongallery } = editor({
            type: 'gallery',
            gallery,
        });

        expect([
            value(container, 'blocks[1][gallery][0][file]'),
            value(container, 'blocks[1][gallery][0][credit]'),
        ]).toEqual(['9', 'Foto: Ida']);
        expect(
            container.querySelector(
                'input[name="blocks[1][gallery][1][image]"]',
            ),
        ).not.toBeNull();
        expect(queryByText('Add an image')).toBeNull();
        expect(
            (
                getByRole('button', {
                    name: 'Move image 1 up',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            (
                getByRole('button', {
                    name: 'Move image 2 down',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);

        await fireEvent.click(
            getByRole('button', { name: 'Move image 1 down' }),
        );
        expect(ongallery).toHaveBeenLastCalledWith([gallery[1], gallery[0]]);
        await fireEvent.click(getByRole('button', { name: 'Move image 2 up' }));
        expect(ongallery).toHaveBeenLastCalledWith([gallery[1], gallery[0]]);
        await fireEvent.click(getByRole('button', { name: 'Remove image 1' }));
        expect(ongallery).toHaveBeenLastCalledWith([gallery[1]]);
        await expectNoAxeViolations(container);

        const short = editor({ type: 'gallery', gallery: [gallery[0]] });
        await fireEvent.click(
            short.getByRole('button', { name: 'Add an image' }),
        );
        expect(short.ongallery.mock.calls[0][0]).toHaveLength(2);
        expect(short.ongallery.mock.calls[0][0][1]).toMatchObject({
            file: null,
            url: null,
            credit: '',
        });
    });

    it('@FR-PUB-019 shows the refusal of the block', () => {
        const { getByText } = editor(
            { type: 'video' },
            { error: 'Block 2: the video was not found.' },
        );

        expect(getByText('Block 2: the video was not found.')).toBeTruthy();
    });
});
