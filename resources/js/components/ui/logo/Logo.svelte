<script lang="ts">
    // The church logo (ADR-0029). Shapes come from shapes.json, colours from the --logo-* tokens,
    // so the light and dark themes recolour it and the favicons (make generate) match it.
    import { cn } from '@/lib/utils';
    import shapes from './shapes.json';
    import { partClass, viewBox } from './shapes';

    let {
        label,
        class: className = '',
        ...rest
    }: {
        /** Accessible name. Leave it out where text next to the logo names the application. */
        label?: string;
        class?: string;
        [key: string]: unknown;
    } = $props();
</script>

<svg
    xmlns="http://www.w3.org/2000/svg"
    viewBox={viewBox(shapes.viewBox)}
    class={cn('shrink-0', className)}
    role={label ? 'img' : undefined}
    aria-label={label}
    aria-hidden={label ? undefined : 'true'}
    focusable="false"
    data-slot="logo"
    {...rest}
>
    {#each shapes.polygons as polygon, index (index)}
        <polygon
            points={polygon.points}
            class={partClass(polygon.part)}
            stroke-width="1"
            stroke-linejoin="round"
        />
    {/each}
    {#each shapes.lines as line, index (index)}
        <line
            x1={line.from[0]}
            y1={line.from[1]}
            x2={line.to[0]}
            y2={line.to[1]}
            class={partClass(line.part)}
            stroke-width="5"
            stroke-linecap="round"
        />
    {/each}
</svg>
