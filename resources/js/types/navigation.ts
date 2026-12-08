import type { LinkComponentBaseProps } from '@inertiajs/core';
import type { Component, SvelteComponent } from 'svelte';

type NavIcon =
    | Component<{ class?: string }>
    | (new (...args: any[]) => SvelteComponent<{ class?: string }>);

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<LinkComponentBaseProps['href']>;
};

export type NavItem = {
    /** A translation key, or the text itself when `literal` is set. */
    title: string;
    /** True when the title is a name somebody entered, shown as it is. */
    literal?: boolean;
    href: NonNullable<LinkComponentBaseProps['href']>;
    icon?: NavIcon;
    isActive?: boolean;
    /** A number of things waiting behind the entry, shown as text and left out at zero (FR-NTF-013, FR-NTF-024). */
    count?: number;
};
