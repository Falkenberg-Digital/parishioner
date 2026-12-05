<script lang="ts">
    import { cn } from '@/lib/utils';

    // The only place where status colours are used (guardrail U3). The text label is required,
    // so a status is never conveyed by colour alone (NFR-A11Y-002).
    type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

    const toneClasses: Record<Tone, string> = {
        neutral: 'bg-status-neutral text-status-neutral-foreground',
        info: 'bg-status-info text-status-info-foreground',
        success: 'bg-status-success text-status-success-foreground',
        warning: 'bg-status-warning text-status-warning-foreground',
        danger: 'bg-status-danger text-status-danger-foreground',
    };

    let {
        label,
        tone = 'neutral',
        class: className = '',
    }: {
        label: string;
        tone?: Tone;
        class?: string;
    } = $props();
</script>

<span
    data-slot="status-badge"
    class={cn(
        'inline-flex w-fit shrink-0 items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap',
        toneClasses[tone],
        className,
    )}
>
    <span aria-hidden="true" class="size-1.5 rounded-full bg-current"></span>
    {label}
</span>
