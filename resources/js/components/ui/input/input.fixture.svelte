<script lang="ts">
    // Test fixture: renders every variant of this component for input.test.ts.
    import { Input } from '.';

    let value = $state('');
</script>

<label>Name <Input bind:value /></label>
<label>Locked <Input value="fixed" disabled /></label>
<p>Typed: {value}</p>
