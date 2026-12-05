// Vitest setup: the English catalogue as the shared Inertia props, and a clean DOM per test.
import { cleanup } from '@testing-library/svelte';
import fc from 'fast-check';
import { afterEach, vi } from 'vitest';
import messages from '../../../lang/en.json';

// Cases per property: 100 on a pull request, PROPERTY_RUNS (1,000 in the nightly run) otherwise.
const runs = Number(import.meta.env.PROPERTY_RUNS ?? '100');
fc.configureGlobal({
    numRuns: Number.isInteger(runs) && runs >= 100 ? runs : 100,
});

vi.mock('@inertiajs/svelte', async (importOriginal) => {
    const original = await importOriginal<typeof import('@inertiajs/svelte')>();

    return {
        ...original,
        page: { props: { i18n: { locale: 'en', messages } } },
    };
});

// jsdom has no Web Animations API; Svelte transitions need a stub that finishes at once.
if (!('animate' in Element.prototype)) {
    Object.defineProperty(Element.prototype, 'animate', {
        value: (): Animation => {
            const animation = {
                onfinish: null as (() => void) | null,
                cancel: () => {},
                finished: Promise.resolve(),
            };
            queueMicrotask(() => animation.onfinish?.());

            return animation as unknown as Animation;
        },
    });
}

// jsdom has no media queries and no layout; components only need the APIs to exist.
window.matchMedia ??= (query: string): MediaQueryList =>
    ({
        matches: false,
        media: query,
        onchange: null,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
    }) as MediaQueryList;

globalThis.ResizeObserver ??= class {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
};

afterEach(() => {
    cleanup();
    document.documentElement.className = '';
});
