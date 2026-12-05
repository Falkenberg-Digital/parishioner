<script lang="ts">
    // Test fixture: renders every variant of this component for tooltip.test.ts.
    import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '.';
</script>

<TooltipProvider>
    <Tooltip open>
        <TooltipTrigger>Hover me</TooltipTrigger>
        <TooltipContent>Tooltip text</TooltipContent>
    </Tooltip>
</TooltipProvider>
