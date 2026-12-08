import { render } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import type { StoredBlock } from '@/lib/posts';
import { expectNoAxeViolations } from '@/test/axe';
import PostBlocks from './PostBlocks.svelte';

const block = (id: number, more: Partial<StoredBlock>): StoredBlock => ({
    id,
    type: 'paragraph',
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

const file = (name: string, bytes: number) => ({
    id: 3,
    name,
    bytes,
    url: `/posts/1/files/3`,
    width: 400,
    height: 300,
});

const byTest = (container: HTMLElement, name: string): HTMLElement | null =>
    container.querySelector(`[data-test="${name}"]`);

describe('PostBlocks', () => {
    it('@FR-PUB-019 @FR-PUB-020 @FR-PUB-021 @FR-PUB-022 shows each kind of block in its order', async () => {
        const { container, getByText } = render(PostBlocks, {
            props: {
                blocks: [
                    block(1, {
                        html: '<h2>Programm</h2><p>Mit <strong>Chor</strong>.</p>',
                    }),
                    block(2, {
                        type: 'image',
                        file: file('bild.jpg', 2048),
                        credit: 'Foto: Eva',
                        placement: 'inline',
                    }),
                    block(3, {
                        type: 'image',
                        file: file('gross.jpg', 2048),
                        credit: 'Foto: Max',
                        placement: 'large',
                    }),
                    block(4, {
                        type: 'file',
                        file: file('plan.pdf', 100),
                        label: null,
                    }),
                    block(5, {
                        type: 'file',
                        file: file('flyer.pdf', 5120),
                        label: 'Flyer',
                    }),
                    block(6, {
                        type: 'video',
                        video: { platform: 'vimeo', id: '76979871' },
                    }),
                    block(7, {
                        type: 'map',
                        map: {
                            address: 'Kirchweg 1, Stetten',
                            latitude: 47.4,
                            longitude: 8.3,
                        },
                    }),
                    block(8, {
                        type: 'gallery',
                        gallery: [
                            {
                                file: 9,
                                url: '/posts/1/files/9',
                                credit: 'Foto: Ida',
                                width: 10,
                                height: 10,
                            },
                        ],
                    }),
                ],
            },
        });

        expect(
            byTest(container, 'block-paragraph')?.querySelector('h2')
                ?.textContent,
        ).toBe('Programm');
        expect(getByText('Foto: Eva').closest('figure')?.className).toContain(
            'sm:max-w-xs',
        );
        expect(
            getByText('Foto: Max').closest('figure')?.className,
        ).not.toContain('sm:max-w-xs');
        const files = container.querySelectorAll(
            '[data-test="block-file-link"]',
        );
        expect([...files].map((link) => link.textContent)).toEqual([
            'plan.pdf',
            'Flyer',
        ]);
        expect(getByText('(1 KB)')).toBeTruthy();
        expect(getByText('(5 KB)')).toBeTruthy();
        expect(
            byTest(container, 'block-video-link')?.getAttribute('href'),
        ).toBe('https://vimeo.com/76979871');
        expect(byTest(container, 'block-video-link')?.textContent).toBe(
            'Watch the video on Vimeo',
        );
        expect(byTest(container, 'block-map-link')?.getAttribute('href')).toBe(
            'https://map.geo.admin.ch/?swisssearch=47.4%2C8.3',
        );
        expect(getByText('Foto: Ida')).toBeTruthy();
        await expectNoAxeViolations(container);
    });

    it('@FR-PUB-026 shows raw HTML only in a frame without scripts', () => {
        // axe cannot enter a frame in jsdom; the frame's title is asserted instead.
        const { container } = render(PostBlocks, {
            props: {
                blocks: [block(10, { type: 'raw_html', html: '<p>Code</p>' })],
            },
        });
        const frame = byTest(container, 'block-raw-html') as HTMLIFrameElement;

        expect(frame.getAttribute('sandbox')).toBe('');
        expect(frame.getAttribute('srcdoc')).toBe('<p>Code</p>');
        expect(frame.getAttribute('title')).toBe('Preview of the HTML code');
    });

    it('@FR-PUB-019 shows nothing of a block that lacks what it needs', () => {
        const { container } = render(PostBlocks, {
            props: {
                blocks: [
                    block(1, { html: null }),
                    block(2, { type: 'image' }),
                    block(3, { type: 'file' }),
                    block(4, { type: 'video' }),
                    block(5, { type: 'map' }),
                    block(6, { type: 'raw_html' }),
                ],
            },
        });

        expect(byTest(container, 'post-blocks')?.children.length).toBe(0);
    });
});
