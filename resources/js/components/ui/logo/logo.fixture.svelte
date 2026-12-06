<script lang="ts">
    // Test fixture: renders every variant of this component for logo.test.ts.
    import { Logo } from '.';
</script>

<Logo class="size-8" />
<Logo class="size-16" label="Parishioner" />
<div class="dark">
    <Logo class="size-8" label="Parishioner, dark theme" />
</div>
