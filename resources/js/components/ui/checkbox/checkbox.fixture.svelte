<script lang="ts">
    // Test fixture: renders every variant of this component for checkbox.test.ts.
    import { Checkbox } from '.';

    let checked = $state(false);
</script>

<label>
    <Checkbox bind:checked name="terms" />
    Accept {checked ? 'yes' : 'no'}
</label>
<label>
    <Checkbox checked={true} disabled />
    Locked
</label>
