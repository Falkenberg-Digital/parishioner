<script lang="ts">
    // Test fixture for colour-palette.test.ts: the palette in a form, with a stored colour.
    import { ColourPalette } from '.';

    let { stored = '' }: { stored?: string } = $props();
</script>

<form data-test="form">
    <ColourPalette id="colour" name="colour" label="Colour" value={stored} />
</form>
