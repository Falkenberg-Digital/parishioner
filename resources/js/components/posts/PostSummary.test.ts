import { page } from '@inertiajs/svelte';
import { render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { PostRow } from '@/lib/posts';
import { expectNoAxeViolations } from '@/test/axe';
import PostSummary from './PostSummary.svelte';

const props = page.props as Record<string, unknown>;

// 1 May 2027 and 1 May 2028, 00:00 in Zurich.
const MAY_2027 = 1_809_122_400;
const MAY_2028 = 1_840_744_800;

const post = (more: Partial<PostRow> = {}): PostRow => ({
    id: 7,
    title: 'Pfarreifest',
    lead: 'Alle sind eingeladen.',
    status: 'finished',
    state: 'published',
    start: { at: MAY_2027, time: false },
    end: null,
    endsAt: MAY_2028,
    fixedPosition: null,
    areas: [],
    image: null,
    ...more,
});

describe('PostSummary', () => {
    beforeEach(() => {
        props.formatting = {
            locale: 'en-GB',
            timeZone: 'Europe/Zurich',
            dateOrder: 'dmy',
            weekStart: 1,
        };
    });

    afterEach(() => {
        delete props.formatting;
    });

    it('@FR-PUB-015 shows the title as a link, the lead, the state and the open period with its last day', async () => {
        const { container, getByRole, getByText } = render(PostSummary, {
            props: { post: post() },
        });

        expect(
            getByRole('link', { name: 'Pfarreifest' }).getAttribute('href'),
        ).toMatch(/\/posts\/7$/);
        expect(getByText('Alle sind eingeladen.')).toBeTruthy();
        expect(getByText('Published')).toBeTruthy();
        const period =
            container.querySelector('[data-test="post-period"]')?.textContent ??
            '';
        expect(period).toContain('01/05/2027');
        expect(period).toContain('01/05/2028');
        expect(
            container.querySelector('[data-test="post-not-yet-active"]'),
        ).toBeNull();
        expect(container.querySelector('img')).toBeNull();
        expect(getByText('Calculated position')).toBeTruthy();
        await expectNoAxeViolations(container);
    });

    it('@FR-PUB-012 @FR-PUB-032 says when a finished post starts, and shows its end, position, areas and image', () => {
        const { container, getByText } = render(PostSummary, {
            props: {
                post: post({
                    state: 'scheduled',
                    end: { at: MAY_2028, time: false },
                    fixedPosition: 2,
                    areas: ['Pfarrei', 'Jugend'],
                    image: { url: '/posts/7/image', width: 800, height: 600 },
                }),
            },
        });

        expect(
            container.querySelector('[data-test="post-not-yet-active"]')
                ?.textContent,
        ).toContain('01/05/2027');
        expect(
            container.querySelector('[data-test="post-period"]')?.textContent,
        ).toContain('01/05/2028');
        expect(getByText('Not yet active')).toBeTruthy();
        expect(getByText('Pfarrei, Jugend')).toBeTruthy();
        expect(container.querySelector('img')?.getAttribute('src')).toBe(
            '/posts/7/image',
        );
        expect(getByText('Fixed at position 2')).toBeTruthy();
    });
});
