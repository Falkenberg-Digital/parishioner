<script lang="ts">
    import { DropdownMenu as MenuPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let {
        asChild = false,
        class: className = '',
        onSelect,
        'data-test': dataTest,
        children,
    }: {
        asChild?: boolean;
        class?: string;
        onSelect?: () => void;
        'data-test'?: string;
        children?: Snippet<[Record<string, unknown>]>;
    } = $props();

    const classes = $derived(
        cn(
            'flex min-h-8 w-full cursor-pointer items-center rounded-sm px-2 py-1.5 text-sm outline-none select-none hover:bg-accent hover:text-accent-foreground data-highlighted:bg-accent data-highlighted:text-accent-foreground',
            className,
        ),
    );
</script>

{#if asChild}
    <MenuPrimitive.Item {onSelect}>
        {#snippet child({ props })}
            {@render children?.({ ...props, class: classes })}
        {/snippet}
    </MenuPrimitive.Item>
{:else}
    <MenuPrimitive.Item class={classes} {onSelect} data-test={dataTest}>
        {@render children?.({})}
    </MenuPrimitive.Item>
{/if}
