<script lang="ts">
    let {
        message = '',
        class: className = '',
    }: {
        message?: string;
        class?: string;
    } = $props();
</script>

<!-- An error that appears is read out at once; its text names the field and the correction (NFR-A11Y-015). -->
{#if message}
    <div class={className}>
        <p role="alert" class="text-sm text-destructive-foreground">{message}</p>
    </div>
{/if}
