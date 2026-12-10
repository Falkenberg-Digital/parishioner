<script lang="ts">
    // Test fixture: renders every variant of this component for popover.test.ts.
    import { Popover, PopoverContent, PopoverTrigger } from '.';

    let open = $state(false);
</script>

<Popover bind:open>
    <PopoverTrigger>Open panel</PopoverTrigger>
    <PopoverContent label="Settings">
        <p>Panel content</p>
        <button type="button">Inside</button>
    </PopoverContent>
</Popover>
<p>Open: {open}</p>
