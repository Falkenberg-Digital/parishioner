<script lang="ts">
    // Test fixture for grip.test.ts: three rows in a list, each with its handle.
    import { Grip } from '.';
    import { moved } from '@/lib/lists';

    let rows = $state(['a', 'b', 'c']);
</script>

<ol data-test="rows">
    {#each rows as row, position (row)}
        <li data-test="row">
            {row}
            <Grip index={position} count={rows.length} label={`Move ${row}`} onmove={(from, to) => (rows = moved(rows, from, to))} />
        </li>
    {/each}
</ol>
