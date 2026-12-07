<script lang="ts">
    import Check from '@lucide/svelte/icons/check';
    import { cn } from '@/lib/utils';

    // A choice of one status colour, shown as colour swatches (guardrail U3 keeps the colours in
    // this folder). The chosen swatch is full, ringed and ticked, the others are faded; every
    // swatch has the name of its colour, so a colour is never conveyed by colour alone
    // (NFR-A11Y-002). A tone of null is the choice of no colour.
    type Tone = 'success' | 'warning' | 'danger';

    const swatchClasses: Record<Tone, string> = {
        success: 'bg-status-success-foreground text-status-success',
        warning: 'bg-status-warning-foreground text-status-warning',
        danger: 'bg-status-danger-foreground text-status-danger',
    };

    let {
        name,
        label,
        value = $bindable(),
        options,
        class: className = '',
        'data-test': dataTest,
    }: {
        /** The group of the radio buttons; unique on the page. */
        name: string;
        /** What the choice is, for the group. */
        label: string;
        value: string;
        options: { value: string; label: string; tone: Tone | null }[];
        class?: string;
        'data-test'?: string;
    } = $props();
</script>

<div role="radiogroup" aria-label={label} class={cn('flex items-center gap-2', className)} data-test={dataTest}>
    {#each options as option (option.value)}
        <label class="relative inline-flex size-7 cursor-pointer" title={option.label}>
            <input
                type="radio"
                {name}
                value={option.value}
                checked={value === option.value}
                onchange={() => (value = option.value)}
                class="peer absolute inset-0 size-full cursor-pointer opacity-0"
                aria-label={option.label}
                data-colour={option.value}
            />
            <span
                aria-hidden="true"
                class={cn(
                    'pointer-events-none flex size-7 items-center justify-center rounded-full opacity-40 transition-opacity hover:opacity-70 peer-checked:opacity-100 peer-checked:ring-2 peer-checked:ring-foreground peer-checked:ring-offset-2 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-4 peer-focus-visible:outline-ring',
                    option.tone === null ? 'border border-input bg-[repeating-linear-gradient(45deg,var(--color-muted)_0_4px,var(--color-background)_4px_8px)] text-foreground' : swatchClasses[option.tone],
                )}
            >
                {#if value === option.value}<Check class="size-4" />{/if}
            </span>
        </label>
    {/each}
</div>
