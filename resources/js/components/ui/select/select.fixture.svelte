<script lang="ts">
    // Test fixture: renders every variant of this component for select.test.ts.
    import { Select, SelectContent, SelectGroup, SelectItem, SelectLabel, SelectSeparator, SelectTrigger } from '.';

    let value = $state('one');
</script>

<Select type="single" bind:value>
    <SelectTrigger aria-label="Choose a number">{value}</SelectTrigger>
    <SelectContent>
        <SelectGroup>
            <SelectLabel>Numbers</SelectLabel>
            <SelectItem value="one" label="One" />
            <SelectSeparator />
            <SelectItem value="two" label="Two" />
        </SelectGroup>
    </SelectContent>
</Select>
