<script lang="ts">
    // Test fixture: renders every variant of this component for status-badge.test.ts.
    import { StatusBadge } from '.';

    const tones = ['neutral', 'info', 'success', 'warning', 'danger'] as const;
</script>

{#each tones as tone (tone)}
    <StatusBadge label={tone} {tone} />
{/each}
<StatusBadge label="default tone" class="extra" />
