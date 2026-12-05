<script lang="ts">
    // Test fixture: renders every variant of this component for badge.test.ts.
    import { Badge } from '.';

    const variants = ['default', 'secondary', 'destructive', 'outline'] as const;
</script>

{#each variants as variant (variant)}
    <Badge {variant}>{variant}</Badge>
{/each}
