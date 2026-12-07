import { afterEach, describe, expect, it } from 'vitest';
import { fillViewport } from './fill';

describe('fillViewport', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('limits an element to the height left below it in the window, never less than its floor', () => {
        const node = document.createElement('div');
        document.body.append(node);
        node.getBoundingClientRect = () => ({ top: 200 }) as DOMRect;
        window.innerHeight = 900;
        const action = fillViewport(node);
        expect(node.style.maxHeight).toBe('684px');

        window.innerHeight = 400;
        window.dispatchEvent(new Event('resize'));
        expect(node.style.maxHeight).toBe('320px');

        action.destroy();
        window.innerHeight = 1000;
        window.dispatchEvent(new Event('resize'));
        expect(node.style.maxHeight).toBe('320px');
    });
});
