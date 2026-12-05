<script lang="ts">
    import { t } from '@/lib/i18n';
    import type { Component, SvelteComponent } from 'svelte';
    import { themeState } from '@/lib/theme.svelte';
    import type { Appearance } from '@/types';
    import { Monitor, Moon, Sun } from '@/components/ui/icon';

    const { appearance, updateAppearance } = themeState();

    type IconComponent =
        | Component<{ class?: string }>
        | (new (...args: any[]) => SvelteComponent<{ class?: string }>);

    const tabs: { value: Appearance; Icon: IconComponent; label: string }[] = [
        { value: 'light', Icon: Sun, label: 'appearance.light' },
        { value: 'dark', Icon: Moon, label: 'appearance.dark' },
        { value: 'system', Icon: Monitor, label: 'appearance.system' },
    ];

    function handleAppearanceChange(value: Appearance) {
        updateAppearance(value);
    }
</script>

<div
    class="inline-flex gap-1 rounded-lg bg-muted p-1"
>
    {#each tabs as { value, Icon, label } (value)}
        <button
            onclick={() => handleAppearanceChange(value)}
            class="flex items-center rounded-md px-3.5 py-1.5 transition-colors {appearance.value ===
            value
                ? 'bg-background text-foreground shadow-xs'
                : 'text-muted-foreground hover:bg-accent hover:text-foreground'}"
        >
            <Icon class="-ml-1 h-4 w-4" />
            <span class="ml-1.5 text-sm">{t(label)}</span>
        </button>
    {/each}
</div>
