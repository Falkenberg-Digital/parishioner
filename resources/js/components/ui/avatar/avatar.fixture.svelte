<script lang="ts">
    // Test fixture: renders every variant of this component for avatar.test.ts.
    import { Avatar, AvatarFallback, AvatarImage } from '.';
</script>

<Avatar>
    <AvatarImage src="/missing.png" alt="Anna Muster" />
    <AvatarFallback>AM</AvatarFallback>
</Avatar>
