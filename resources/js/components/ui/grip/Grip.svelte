<script lang="ts">
    // The handle of a row in an ordered list: drag it with the pointer, or focus it and press the
    // arrow keys (up and down move the row one place). The rows are the children of the list
    // element the handle sits in; the page applies the move through `onmove`.
    import { tick } from 'svelte';
    import { GripVertical } from '@/components/ui/icon';

    let {
        index,
        count,
        label,
        onmove,
        ...rest
    }: {
        /** Where the row stands now. */
        index: number;
        /** How many rows the list has. */
        count: number;
        /** The accessible name of the handle, which names the row. */
        label: string;
        /** Asked to move the row from one place to another. */
        onmove: (from: number, to: number) => void;
        [key: string]: unknown;
    } = $props();

    let handle = $state<HTMLButtonElement | null>(null);
    let dragged = $state(false);

    function row(): HTMLElement | null {
        return handle?.closest('li') ?? null;
    }

    async function key(event: KeyboardEvent) {
        const step = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;
        const to = index + step;

        if (step === 0 || to < 0 || to >= count) {
            return;
        }

        event.preventDefault();
        const list = row()?.parentElement ?? null;
        onmove(index, to);
        await tick();
        (list?.children[to]?.querySelector('[data-grip]') as HTMLElement | null)?.focus();
    }

    function down(event: PointerEvent) {
        const item = row();
        const target = event.currentTarget as HTMLElement;

        if (item === null || item.parentElement === null || event.button !== 0) {
            return;
        }

        const rows = [...item.parentElement.children] as HTMLElement[];
        const height = item.offsetHeight;
        const start = event.clientY;
        let to = index;

        event.preventDefault();
        target.setPointerCapture(event.pointerId);
        dragged = true;

        const move = (next: PointerEvent) => {
            const delta = next.clientY - start;
            item.style.transform = `translateY(${delta}px)`;
            to = Math.max(0, Math.min(rows.length - 1, index + Math.round(delta / height)));
            rows.forEach((other, place) => {
                if (place === index) {
                    return;
                }

                const shift = index < to && place > index && place <= to ? -height : index > to && place < index && place >= to ? height : 0;
                other.style.transform = shift === 0 ? '' : `translateY(${shift}px)`;
            });
        };
        const up = () => {
            target.removeEventListener('pointermove', move);
            target.removeEventListener('pointerup', up);
            target.removeEventListener('pointercancel', up);
            rows.forEach((other) => (other.style.transform = ''));
            dragged = false;

            if (to !== index) {
                onmove(index, to);
            }
        };

        target.addEventListener('pointermove', move);
        target.addEventListener('pointerup', up);
        target.addEventListener('pointercancel', up);
    }
</script>

<button
    bind:this={handle}
    type="button"
    class="inline-flex size-8 shrink-0 touch-none items-center justify-center rounded-md text-muted-foreground hover:bg-accent {dragged ? 'cursor-grabbing' : 'cursor-grab'}"
    aria-label={label}
    data-grip
    onkeydown={key}
    onpointerdown={down}
    {...rest}
>
    <GripVertical class="size-4" aria-hidden="true" />
</button>
