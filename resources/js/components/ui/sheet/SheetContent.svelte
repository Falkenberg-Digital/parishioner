<script lang="ts">
    import X from '@lucide/svelte/icons/x';
    import { Dialog as SheetPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { t } from '@/lib/i18n';
    import { cn } from '@/lib/utils';

    let {
        side = 'right',
        class: className = '',
        children,
    }: {
        side?: 'right' | 'left' | 'top' | 'bottom';
        class?: string;
        children?: Snippet;
    } = $props();

    const sideClasses: Record<string, string> = {
        right: 'inset-y-0 right-0 h-full w-3/4 sm:max-w-sm',
        left: 'inset-y-0 left-0 h-full w-3/4 sm:max-w-sm',
        top: 'inset-x-0 top-0 h-auto',
        bottom: 'inset-x-0 bottom-0 h-auto',
    };
</script>

<SheetPrimitive.Portal>
    <SheetPrimitive.Overlay class="fixed inset-0 z-50 bg-overlay" />
    <SheetPrimitive.Content
        class={cn(
            'fixed z-50 flex flex-col gap-4 overflow-y-auto bg-background p-6 shadow-lg',
            sideClasses[side] ?? sideClasses.right,
            className,
        )}
    >
        {@render children?.()}
        <SheetPrimitive.Close
            class="absolute top-3 right-3 inline-flex size-8 items-center justify-center rounded-sm opacity-70 hover:opacity-100"
        >
            <X class="size-4" aria-hidden="true" />
            <span class="sr-only">{t('common.close')}</span>
        </SheetPrimitive.Close>
    </SheetPrimitive.Content>
</SheetPrimitive.Portal>
