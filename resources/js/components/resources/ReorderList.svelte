<script lang="ts" generics="T extends { id: number }">
    // A list whose rows are reordered by dragging a handle, or with the arrow keys on the focused handle
    // (NFR-A11Y-006). The list reports each change as a number of places to move one row; the caller
    // saves it. While the save runs the list shows the new order.
    import { GripVertical } from '@/components/ui/icon';
    import type { Snippet } from 'svelte';
    import { tick } from 'svelte';
    import { t } from '@/lib/i18n';

    let {
        items,
        label,
        onmove,
        row,
        below = undefined,
        test = undefined,
        class: className = 'rounded-lg border border-border',
    }: {
        items: T[];
        /** What a row is called, for the label of its handle. */
        label: (item: T) => string;
        /** Moves a row by `steps` places (negative is up) and resolves when it is saved. */
        onmove: (item: T, steps: number) => Promise<void>;
        row: Snippet<[T]>;
        /** What stands under a row, inside it and moving with it, such as the areas below an area. */
        below?: Snippet<[T]>;
        test?: string;
        /** The frame of the list; a list inside a row has none. */
        class?: string;
    } = $props();

    let pending = $state<T[] | null>(null);
    const shown = $derived(pending ?? items);

    type Drag = {
        id: number;
        from: number;
        to: number;
        startY: number;
        tops: DOMRect[];
        rows: HTMLElement[];
    };
    let drag: Drag | null = null;
    let list: HTMLUListElement;

    async function commit(from: number, to: number): Promise<void> {
        if (from === to) {
            return;
        }

        const item = shown[from];
        const next = [...shown];
        next.splice(to, 0, next.splice(from, 1)[0]);
        pending = next;
        try {
            await onmove(item, to - from);
        } finally {
            pending = null;
        }

        await tick();
        list.querySelector<HTMLElement>(`[data-handle="${item.id}"]`)?.focus();
    }

    function start(event: PointerEvent, index: number): void {
        if (event.button !== 0) {
            return;
        }

        const rows = [...list.children] as HTMLElement[];
        const handle = event.currentTarget as HTMLElement;
        handle.setPointerCapture(event.pointerId);
        drag = {
            id: shown[index].id,
            from: index,
            to: index,
            startY: event.clientY,
            tops: rows.map((r) => r.getBoundingClientRect()),
            rows,
        };
        rows[index].dataset.lifted = 'true';
        rows.forEach((r, i) => {
            if (i !== index) {
                r.dataset.sliding = 'true';
            }
        });
        event.preventDefault();
    }

    function move(event: PointerEvent): void {
        if (!drag) {
            return;
        }

        const { from, tops, rows } = drag;
        const own = tops[from];
        const offset = Math.max(
            tops[0].top - own.top,
            Math.min(tops[tops.length - 1].top - own.top, event.clientY - drag.startY),
        );
        rows[from].style.transform = `translateY(${offset}px)`;
        const middle = own.top + offset + own.height / 2;
        const found = tops.findIndex((r) => middle >= r.top && middle <= r.bottom);
        const to = found >= 0 ? found : middle < tops[0].top ? 0 : tops.length - 1;
        drag.to = to;
        rows.forEach((r, i) => {
            if (i === from) {
                return;
            }

            const shift =
                from < to && i > from && i <= to
                    ? -own.height
                    : from > to && i < from && i >= to
                      ? own.height
                      : 0;
            r.style.transform = `translateY(${shift}px)`;
        });
    }

    function end(): void {
        if (!drag) {
            return;
        }

        const { from, to, rows, tops } = drag;
        drag = null;
        // Let the dropped row settle into its slot, then save and show the saved order.
        rows[from].dataset.settling = 'true';
        rows[from].style.transform = `translateY(${tops[to].top - tops[from].top}px)`;
        setTimeout(() => {
            rows.forEach((r) => {
                r.style.transform = '';
                delete r.dataset.lifted;
                delete r.dataset.sliding;
                delete r.dataset.settling;
            });
            void commit(from, to);
        }, 150);
    }

    function key(event: KeyboardEvent, index: number): void {
        const step = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;
        if (step === 0 || index + step < 0 || index + step >= shown.length) {
            return;
        }

        event.preventDefault();
        void commit(index, index + step);
    }
</script>

<ul
    bind:this={list}
    class="reorder-list divide-y divide-border {className}"
    data-test={test}
>
    {#each shown as item, index (item.id)}
        <li
            class="relative flex flex-wrap items-center justify-between gap-3 px-3 py-3 data-[lifted=true]:z-10 data-[lifted=true]:cursor-grabbing data-[lifted=true]:rounded-lg data-[lifted=true]:bg-background data-[lifted=true]:shadow-lg data-[sliding=true]:transition-transform data-[sliding=true]:duration-150 data-[settling=true]:transition-transform data-[settling=true]:duration-150"
            data-test={test ? `${test}-row` : undefined}
        >
            <div class="flex min-w-0 flex-1 items-center gap-2">
                <button
                    type="button"
                    class="inline-flex size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    aria-label={t('resources.reorder', { name: label(item) })}
                    data-handle={item.id}
                    onpointerdown={(event) => start(event, index)}
                    onpointermove={move}
                    onpointerup={end}
                    onpointercancel={end}
                    onkeydown={(event) => key(event, index)}
                >
                    <GripVertical class="size-4" aria-hidden="true" />
                </button>
                {@render row(item)}
            </div>
            {#if below}
                {@render below(item)}
            {/if}
        </li>
    {/each}
</ul>

