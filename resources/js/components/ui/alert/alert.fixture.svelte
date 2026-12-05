<script lang="ts">
    // Test fixture: renders every variant of this component for alert.test.ts.
    import { Alert, AlertDescription, AlertTitle } from '.';
</script>

<Alert>
    <AlertTitle>Heads up</AlertTitle>
    <AlertDescription>Default alert</AlertDescription>
</Alert>
<Alert variant="destructive" class="extra">
    <AlertTitle>Failure</AlertTitle>
    <AlertDescription>Destructive alert</AlertDescription>
</Alert>
