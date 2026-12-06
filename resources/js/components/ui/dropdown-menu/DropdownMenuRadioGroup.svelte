<script lang="ts">
    import { DropdownMenu as MenuPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        label,
        value,
        onValueChange,
        children,
    }: {
        label: string;
        value: string;
        onValueChange: (value: string) => void;
        children?: Snippet;
    } = $props();
</script>

<MenuPrimitive.RadioGroup {value} {onValueChange}>
    <MenuPrimitive.GroupHeading class="px-2 py-1.5 text-xs font-medium text-muted-foreground">
        {label}
    </MenuPrimitive.GroupHeading>
    {@render children?.()}
</MenuPrimitive.RadioGroup>
