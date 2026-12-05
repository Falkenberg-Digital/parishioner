<script lang="ts">
    // Test fixture: renders every variant of this component for button.test.ts.
    import { Button } from '.';

    const variants = ['default', 'secondary', 'destructive', 'outline', 'ghost', 'link'] as const;
    const sizes = ['default', 'sm', 'lg'] as const;
    let clicks = $state(0);
</script>

{#each variants as variant (variant)}
    {#each sizes as size (size)}
        <Button {variant} {size}>{variant} {size}</Button>
    {/each}
{/each}
<Button size="icon" aria-label="Icon only">+</Button>
<Button disabled>Disabled</Button>
<Button variant="link" asChild>
    {#snippet children(props)}
        <a {...props} href="/elsewhere">As link</a>
    {/snippet}
</Button>
<Button onclick={() => clicks++}>Clicked {clicks}</Button>
