<script lang="ts">
    // Test fixture: renders every variant of this component for sheet.test.ts.
    import { Sheet, SheetClose, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle, SheetTrigger } from '.';

    let { side = 'right' }: { side?: 'left' | 'right' | 'top' | 'bottom' } = $props();
</script>

<Sheet>
    <SheetTrigger>Open sheet</SheetTrigger>
    <SheetContent {side}>
        <SheetHeader>
            <SheetTitle>Sheet title</SheetTitle>
            <SheetDescription>Sheet description</SheetDescription>
        </SheetHeader>
        <SheetFooter>
            <SheetClose>Done</SheetClose>
        </SheetFooter>
    </SheetContent>
</Sheet>
