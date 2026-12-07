/** The space kept below an element that fills the window, and the least height it keeps. */
const MARGIN = 16;
const FLOOR = 320;

/**
 * Limits an element to the height of the window below its top, so that a scrolled grid fills the
 * rest of the page and scrolls inside it; recomputed when the window changes size. A print style
 * lifts the limit.
 */
export function fillViewport(node: HTMLElement): { destroy: () => void } {
    const fit = () => {
        const top = node.getBoundingClientRect().top + window.scrollY;
        node.style.maxHeight = `${Math.max(FLOOR, window.innerHeight - top - MARGIN)}px`;
    };
    fit();
    window.addEventListener('resize', fit);

    return { destroy: () => window.removeEventListener('resize', fit) };
}
