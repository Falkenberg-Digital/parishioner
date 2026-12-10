import { page } from '@inertiajs/svelte';
import { fireEvent, render, screen } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { NavGroup } from '@/lib/navigation';
import { expectNoAxeViolations } from '@/test/axe';
import Fixture from './NavMain.fixture.svelte';

const groups: NavGroup[] = [
    {
        label: 'nav.schedule',
        items: [
            { title: 'nav.bookings', href: '/schedule/bookings' },
            { title: 'nav.calendar', href: '/schedule/calendar' },
        ],
    },
    {
        label: 'nav.people',
        items: [{ title: 'nav.directory', href: '/people' }],
    },
];

const setCurrentUrl = (url: string) => {
    Object.assign(page, { url });
};

const section = (name: string) => screen.getByRole('button', { name });

const menuOf = (button: HTMLElement) =>
    document.getElementById(button.getAttribute('aria-controls') ?? '');

describe('NavMain', () => {
    beforeEach(() => {
        localStorage.clear();
        setCurrentUrl('/');
    });

    afterEach(() => {
        localStorage.clear();
    });

    it('folds a section away when its label is clicked @NFR-A11Y-006', async () => {
        const { container } = render(Fixture, { props: { groups } });

        const button = section('Schedule');
        const menu = menuOf(button);

        expect(button.getAttribute('aria-expanded')).toBe('true');
        expect(menu?.hasAttribute('hidden')).toBe(false);

        await fireEvent.click(button);

        expect(button.getAttribute('aria-expanded')).toBe('false');
        expect(menu?.hasAttribute('hidden')).toBe(true);
        await expectNoAxeViolations(container);
    });

    it('remembers the folded sections between visits @NFR-A11Y-006', async () => {
        const { unmount } = render(Fixture, { props: { groups } });

        await fireEvent.click(section('Schedule'));
        unmount();

        render(Fixture, { props: { groups } });

        const button = section('Schedule');
        const menu = menuOf(button);

        expect(button.getAttribute('aria-expanded')).toBe('false');
        expect(menu?.hasAttribute('hidden')).toBe(true);
    });

    it('keeps the section of the page in view open @NFR-A11Y-006', () => {
        setCurrentUrl('/people');
        localStorage.setItem(
            'nav-closed-sections',
            JSON.stringify(['nav.people']),
        );

        render(Fixture, { props: { groups } });

        const button = section('People');
        const menu = menuOf(button);

        expect(button.getAttribute('aria-expanded')).toBe('true');
        expect(menu?.hasAttribute('hidden')).toBe(false);
    });
});
