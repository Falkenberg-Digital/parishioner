<script lang="ts">
    let {
        title,
        description = '',
        variant = 'default',
        level = 2,
    }: {
        title: string;
        description?: string;
        variant?: 'default' | 'small';
        /** 1 for the title of a page: every page has one (ADR-0041 item 4). */
        level?: 1 | 2;
    } = $props();
</script>

<header class={variant === 'small' ? '' : 'mb-8 space-y-0.5'}>
    <svelte:element
        this={`h${level}`}
        class={variant === 'small'
            ? 'mb-0.5 text-base font-medium'
            : 'text-xl font-semibold tracking-tight'}
    >
        {title}
    </svelte:element>
    {#if description}
        <p class="text-sm text-muted-foreground">{description}</p>
    {/if}
</header>
