<script lang="ts">
    // Test fixture: renders every variant of this component for value-marker.test.ts.
    import { ValueMarker } from '.';

    const tokens = [0, 1, 2, 3, 4, 5, 6, 7, 8];
</script>

{#each tokens as token (token)}
    <ValueMarker label={`value ${token}`} {token} />
{/each}
<ValueMarker label="no token" class="extra" />
<ValueMarker label="beyond" token={99} />
