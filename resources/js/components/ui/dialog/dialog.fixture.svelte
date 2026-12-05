<script lang="ts">
    // Test fixture: renders every variant of this component for dialog.test.ts.
    import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from '.';
</script>

<Dialog>
    <DialogTrigger>Open dialog</DialogTrigger>
    <DialogContent>
        <DialogTitle>Dialog title</DialogTitle>
        <DialogDescription>Dialog description</DialogDescription>
        <DialogFooter>
            <DialogClose>Done</DialogClose>
        </DialogFooter>
    </DialogContent>
</Dialog>
