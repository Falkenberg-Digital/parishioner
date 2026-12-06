<script lang="ts">
    // Test fixture: renders every variant of this component for segmented-control.test.ts.
    import { SegmentedControl } from '.';

    let value = $state('roles');
</script>

<SegmentedControl
    label="Catalog"
    options={[
        { value: 'roles', label: 'Roles' },
        { value: 'services', label: 'Services' },
    ]}
    bind:value
/>
<p>Chosen: {value}</p>
