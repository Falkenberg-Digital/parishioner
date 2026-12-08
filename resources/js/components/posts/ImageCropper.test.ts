import { fireEvent, render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import ImageCropper from './ImageCropper.svelte';

const field = (container: HTMLElement, name: string): string =>
    (
        container.querySelector(
            `input[name="${name}"]`,
        ) as HTMLInputElement | null
    )?.value ?? '';

const byTest = (container: HTMLElement, name: string): HTMLElement =>
    container.querySelector(`[data-test="${name}"]`) as HTMLElement;

/** The form labels the file field; the component alone does not. */
function labelled(container: HTMLElement): HTMLElement {
    container.prepend(
        Object.assign(document.createElement('label'), {
            htmlFor: 'image',
            textContent: 'Image',
        }),
    );

    return container;
}

function choose(input: HTMLInputElement, files: File[]): Promise<boolean> {
    Object.defineProperty(input, 'files', { value: files, configurable: true });

    return fireEvent.change(input);
}

describe('ImageCropper', () => {
    const created = vi.fn((file: Blob) => `blob:${(file as File).name}`);
    const revoked = vi.fn();

    beforeEach(() => {
        URL.createObjectURL = created;
        URL.revokeObjectURL = revoked;
        // The frame is 200 × 100 pixels at the top left of the page.
        vi.spyOn(
            HTMLElement.prototype,
            'getBoundingClientRect',
        ).mockReturnValue({
            left: 0,
            top: 0,
            width: 200,
            height: 100,
            right: 200,
            bottom: 100,
            x: 0,
            y: 0,
            toJSON: () => ({}),
        });
        HTMLElement.prototype.setPointerCapture = vi.fn();
    });

    afterEach(() => {
        vi.restoreAllMocks();
        created.mockClear();
        revoked.mockClear();
    });

    it('@FR-PUB-003 shows only the file field until an image is chosen', async () => {
        const { container } = render(ImageCropper, { props: { id: 'image' } });

        expect(
            container.querySelector('input[type="file"]')?.getAttribute('name'),
        ).toBe('image');
        expect(container.querySelector('input[name="crop[x]"]')).toBeNull();
        await expectNoAxeViolations(labelled(container));
    });

    it('@FR-PUB-003 sends the whole image as the region of a chosen file, and a dragged region in either direction', async () => {
        const chosen = vi.fn();
        const { container, getByText } = render(ImageCropper, {
            props: {
                id: 'image',
                name: 'blocks[0][image]',
                crop: 'blocks[0][crop]',
                onchosen: chosen,
            },
        });
        await choose(byTest(container, 'post-image-file') as HTMLInputElement, [
            new File(['x'], 'a.png', { type: 'image/png' }),
        ]);

        expect(chosen).toHaveBeenLastCalledWith(true);
        expect(container.querySelector('img')?.getAttribute('src')).toBe(
            'blob:a.png',
        );
        expect([
            field(container, 'blocks[0][crop][x]'),
            field(container, 'blocks[0][crop][width]'),
        ]).toEqual(['0', '1']);

        const image = container.querySelector('img') as HTMLImageElement;
        Object.defineProperty(image, 'naturalWidth', { value: 2000 });
        Object.defineProperty(image, 'naturalHeight', { value: 1000 });
        await fireEvent.load(image);
        expect(getByText('Keeps 2000 × 1000 pixels')).toBeTruthy();

        const frame = image.parentElement as HTMLElement;
        await fireEvent.pointerDown(frame, {
            clientX: 150,
            clientY: 75,
            pointerId: 1,
        });
        await fireEvent.pointerMove(frame, {
            clientX: 100,
            clientY: 50,
            pointerId: 1,
        });
        expect(field(container, 'blocks[0][crop][x]')).toBe('0.5');
        await fireEvent.pointerUp(frame, {
            clientX: 50,
            clientY: 25,
            pointerId: 1,
        });
        expect([
            field(container, 'blocks[0][crop][x]'),
            field(container, 'blocks[0][crop][y]'),
            field(container, 'blocks[0][crop][width]'),
            field(container, 'blocks[0][crop][height]'),
        ]).toEqual(['0.25', '0.25', '0.5', '0.5']);
        expect(getByText('Keeps 1000 × 500 pixels')).toBeTruthy();
        expect(
            (byTest(container, 'post-image-region') as HTMLElement).style.left,
        ).toBe('25%');

        // A move without a press changes nothing.
        await fireEvent.pointerMove(frame, {
            clientX: 0,
            clientY: 0,
            pointerId: 1,
        });
        await fireEvent.pointerUp(frame, {
            clientX: 0,
            clientY: 0,
            pointerId: 1,
        });
        expect(field(container, 'blocks[0][crop][x]')).toBe('0.25');
        await expectNoAxeViolations(labelled(container));
    });

    it('@FR-PUB-003 keeps the typed percentages and the drawn region in step, and the whole image resets both', async () => {
        const { container, getByText } = render(ImageCropper, {
            props: { id: 'image' },
        });
        await choose(byTest(container, 'post-image-file') as HTMLInputElement, [
            new File(['x'], 'a.png', { type: 'image/png' }),
        ]);

        const left = byTest(container, 'post-image-x') as HTMLInputElement;
        left.value = '10';
        await fireEvent.change(left);
        const width = byTest(container, 'post-image-width') as HTMLInputElement;
        width.value = '50';
        await fireEvent.change(width);
        expect([
            field(container, 'crop[x]'),
            field(container, 'crop[width]'),
        ]).toEqual(['0.1', '0.5']);
        expect(left.value).toBe('10');

        await fireEvent.click(getByText('Whole image'));
        expect([
            field(container, 'crop[x]'),
            field(container, 'crop[width]'),
        ]).toEqual(['0', '1']);
    });

    it('@FR-PUB-003 lets go of the previous picture when another or none is chosen, and when it is removed', async () => {
        const chosen = vi.fn();
        const { container, unmount } = render(ImageCropper, {
            props: { id: 'image', onchosen: chosen },
        });
        const input = byTest(container, 'post-image-file') as HTMLInputElement;
        await choose(input, [new File(['x'], 'a.png', { type: 'image/png' })]);
        await choose(input, [new File(['y'], 'b.png', { type: 'image/png' })]);
        expect(revoked).toHaveBeenCalledWith('blob:a.png');

        await choose(input, []);
        expect(revoked).toHaveBeenCalledWith('blob:b.png');
        expect(chosen).toHaveBeenLastCalledWith(false);
        expect(container.querySelector('img')).toBeNull();

        await choose(input, [new File(['z'], 'c.png', { type: 'image/png' })]);
        unmount();
        expect(revoked).toHaveBeenCalledWith('blob:c.png');
    });

    it('@FR-PUB-003 reads a frame without a size as its corner', async () => {
        vi.spyOn(
            HTMLElement.prototype,
            'getBoundingClientRect',
        ).mockReturnValue({
            left: 0,
            top: 0,
            width: 0,
            height: 0,
            right: 0,
            bottom: 0,
            x: 0,
            y: 0,
            toJSON: () => ({}),
        });
        const { container } = render(ImageCropper, { props: { id: 'image' } });
        await choose(byTest(container, 'post-image-file') as HTMLInputElement, [
            new File(['x'], 'a.png', { type: 'image/png' }),
        ]);
        const frame = (container.querySelector('img') as HTMLImageElement)
            .parentElement as HTMLElement;

        await fireEvent.pointerDown(frame, {
            clientX: 150,
            clientY: 75,
            pointerId: 1,
        });
        await fireEvent.pointerUp(frame, {
            clientX: 50,
            clientY: 25,
            pointerId: 1,
        });
        expect(field(container, 'crop[x]')).toBe('0');
    });
});
