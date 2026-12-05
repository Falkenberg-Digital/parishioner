<script lang="ts">
    // Test fixture: renders every variant of this component for card.test.ts.
    import { Card, CardAction, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '.';
</script>

<Card>
    <CardHeader>
        <CardTitle>Title</CardTitle>
        <CardDescription>Description</CardDescription>
        <CardAction>Action</CardAction>
    </CardHeader>
    <CardContent>Content</CardContent>
    <CardFooter>Footer</CardFooter>
</Card>
