<script lang="ts">
    // Test fixture for status-badge.test.ts: the colour swatches with a chosen value shown beside them.
    import { StatusSwatches } from '.';

    let value = $state('amber');
    const options = [
        { value: 'green', label: 'Green', tone: 'success' as const },
        { value: 'amber', label: 'Amber', tone: 'warning' as const },
        { value: 'red', label: 'Red', tone: 'danger' as const },
        { value: 'hidden', label: 'No colour', tone: null },
    ];
</script>

<StatusSwatches name="colour" label="Colour" bind:value {options} />
<p>Chosen: {value}</p>
