<script lang="ts">
    // A button that opens a small panel below it, such as the jumps of the navigation or the options
    // of a view (ADR-0085 item 22). It is a disclosure, not a menu: the panel holds links and form
    // controls in the reading order. It closes on Escape, on a click outside it, and after a link in
    // it was followed.
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let {
        label,
        align = 'start',
        test,
        children,
    }: {
        label: string;
        /** The edge of the button the panel lines up with. */
        align?: 'start' | 'end';
        test: string;
        children: Snippet;
    } = $props();

    let details: HTMLDetailsElement | undefined = $state();

    function close(event: Event) {
        if (details?.open && event.target instanceof Node && !details.contains(event.target)) {
            details.open = false;
        }
    }

    function escape(event: KeyboardEvent) {
        if (event.key === 'Escape' && details?.open) {
            details.open = false;
            details.querySelector('summary')?.focus();
        }
    }
</script>

<svelte:window onpointerdown={close} onkeydown={escape} />

<details bind:this={details} class="relative" data-test={test}>
    <summary
        class="flex h-8 cursor-pointer list-none items-center gap-1 rounded-md border border-input bg-background px-3 text-sm hover:bg-accent [&::-webkit-details-marker]:hidden"
        data-test={`${test}-button`}
    >
        {label}<span aria-hidden="true">▾</span>
    </summary>
    <div
        class={cn('absolute top-9 z-50 grid min-w-48 gap-2 rounded-lg border border-border bg-popover p-3 text-sm text-popover-foreground shadow-md', align === 'end' ? 'right-0' : 'left-0')}
        data-test={`${test}-panel`}
    >
        {@render children()}
    </div>
</details>
