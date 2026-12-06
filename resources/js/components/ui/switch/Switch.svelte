<script lang="ts">
    // An on/off setting that takes effect at once, such as "Show deactivated". The label stays the same
    // in both states; only the switch changes (ADR-0066, ADR-0068).
    import { cn } from '@/lib/utils';

    let {
        checked = $bindable(false),
        disabled = false,
        class: className = '',
        id,
        ...rest
    }: {
        checked?: boolean;
        disabled?: boolean;
        class?: string;
        id?: string;
        [key: string]: unknown;
    } = $props();
</script>

<button
    type="button"
    role="switch"
    aria-checked={checked}
    data-state={checked ? 'checked' : 'unchecked'}
    data-slot="switch"
    {disabled}
    {id}
    class={cn(
        'peer focus-visible:ring-ring/50 data-[state=checked]:bg-primary data-[state=unchecked]:bg-input inline-flex h-5 w-9 shrink-0 items-center rounded-full border border-transparent p-0.5 shadow-xs transition-colors outline-none focus-visible:ring-3 disabled:cursor-not-allowed disabled:opacity-50',
        className,
    )}
    onclick={() => {
        if (!disabled) checked = !checked;
    }}
    {...rest}
>
    <span
        data-slot="switch-thumb"
        class="bg-background pointer-events-none block size-4 rounded-full shadow-sm transition-transform data-[state=checked]:translate-x-4"
        data-state={checked ? 'checked' : 'unchecked'}
    ></span>
</button>
