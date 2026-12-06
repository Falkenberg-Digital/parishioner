<script lang="ts">
    // Test fixture: renders every variant of this component for switch.test.ts.
    import { Switch } from '.';

    let checked = $state(false);
</script>

<label>
    <Switch bind:checked />
    Show deactivated {checked ? 'on' : 'off'}
</label>
<label>
    <Switch checked={true} disabled />
    Locked
</label>
