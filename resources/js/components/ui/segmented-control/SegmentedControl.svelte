<script lang="ts">
    // Chooses one of a few views of the same page, such as one catalog out of four. Each choice is a
    // button that says whether it is pressed (ADR-0066).
    import { cn } from '@/lib/utils';

    let {
        options,
        value = $bindable(),
        label,
        class: className = '',
    }: {
        options: { value: string; label: string }[];
        value: string;
        /** What is being chosen, as the accessible name of the group. */
        label: string;
        class?: string;
    } = $props();
</script>

<div
    role="group"
    aria-label={label}
    data-slot="segmented-control"
    class={cn('bg-muted inline-flex flex-wrap rounded-lg p-0.5', className)}
>
    {#each options as option (option.value)}
        <button
            type="button"
            aria-pressed={value === option.value}
            data-state={value === option.value ? 'on' : 'off'}
            class="text-muted-foreground hover:text-foreground focus-visible:ring-ring/50 data-[state=on]:bg-background data-[state=on]:text-foreground inline-flex h-8 items-center rounded-md px-3 text-sm font-medium outline-none focus-visible:ring-3 data-[state=on]:shadow-xs"
            onclick={() => (value = option.value)}
        >
            {option.label}
        </button>
    {/each}
</div>
