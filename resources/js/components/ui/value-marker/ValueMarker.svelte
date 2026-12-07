<script lang="ts">
    import { cn } from '@/lib/utils';

    // The only place where the value colours are used (ADR-0080 item 11): the marker of the colour
    // rule of a list. The label of the value is required and stands beside the colour, so that a
    // value is never conveyed by colour alone (NFR-A11Y-002).
    const tokens = [
        'bg-value-none',
        'bg-value-1',
        'bg-value-2',
        'bg-value-3',
        'bg-value-4',
        'bg-value-5',
        'bg-value-6',
        'bg-value-7',
        'bg-value-8',
    ];

    let {
        label,
        token = 0,
        class: className = '',
    }: {
        label: string;
        /** 0 for the neutral colour of a booking without a value, 1 to 8 for the colours of values. */
        token?: number;
        class?: string;
    } = $props();
</script>

<span data-slot="value-marker" data-token={token} class={cn('inline-flex items-center gap-1.5 text-xs', className)}>
    <span aria-hidden="true" class={cn('size-3 shrink-0 rounded-sm', tokens[token] ?? tokens[0])}></span>
    {label}
</span>
