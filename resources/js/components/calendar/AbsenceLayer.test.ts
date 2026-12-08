import { page } from '@inertiajs/svelte';
import { render } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { expectNoAxeViolations } from '@/test/axe';
import type { ComponentProps } from 'svelte';
import AbsenceLayer from './AbsenceLayer.svelte';

const props = page.props as Record<string, unknown>;

function layer(absences: ComponentProps<typeof AbsenceLayer>['absences']) {
    return render(AbsenceLayer, {
        props: {
            absences,
            first: '2026-12-07',
            last: '2026-12-13',
            query: {},
            address: () => '/calendar/week',
        },
    }).container;
}

describe('AbsenceLayer', () => {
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

    it('@FR-CAL-038 says that no staff group is set up', () => {
        expect(
            layer({ offered: [], shown: [], rows: [] }).textContent,
        ).toContain('No staff group is set up yet.');
    });

    it('@FR-CAL-044 @FR-CAL-046 @FR-CAL-039 @FR-CAL-060 shows a row per shown group and marks an absence that goes beyond the week', async () => {
        const container = layer({
            offered: [
                { id: 1, name: 'Seelsorge' },
                { id: 2, name: 'Sekretariat' },
            ],
            shown: [1, 2],
            rows: [
                {
                    group: 1,
                    entries: [
                        {
                            absence: 7,
                            person: 3,
                            name: 'Anna Muster',
                            type: 'Ferien',
                            first: '2026-12-01',
                            last: '2026-12-20',
                        },
                        {
                            absence: 8,
                            person: 4,
                            name: 'Beat Beispiel',
                            type: 'Kurs',
                            first: '2026-12-04',
                            last: '2026-12-09',
                        },
                        {
                            absence: 9,
                            person: 5,
                            name: 'Clara Probst',
                            type: 'Ferien',
                            first: '2026-12-11',
                            last: '2026-12-18',
                        },
                        {
                            absence: 10,
                            person: 6,
                            name: 'Dora Test',
                            type: 'Krank',
                            first: '2026-12-08',
                            last: '2026-12-09',
                        },
                    ],
                },
                { group: 2, entries: [] },
            ],
        });
        const rows = [
            ...container.querySelectorAll('[data-test="absence-row"]'),
        ];
        expect(rows.map((row) => row.querySelector('h3')?.textContent)).toEqual(
            ['Seelsorge', 'Sekretariat'],
        );
        expect(rows[0].textContent).toContain(
            'Anna Muster, Ferien, 01/12/2026 to 20/12/2026 (began earlier, goes on)',
        );
        // Whether it began before or goes on after the week is said in words (FR-CAL-039).
        const entries = [...rows[0].querySelectorAll('li')].map((item) =>
            item.textContent?.trim(),
        );
        expect(entries).toEqual([
            'Anna Muster, Ferien, 01/12/2026 to 20/12/2026 (began earlier, goes on)',
            'Beat Beispiel, Kurs, 04/12/2026 to 09/12/2026 (began earlier)',
            'Clara Probst, Ferien, 11/12/2026 to 18/12/2026 (goes on)',
            'Dora Test, Krank, 08/12/2026 to 09/12/2026',
        ]);
        expect(rows[1].textContent).toContain('No absences in this period.');
        expect(
            (
                container.querySelector(
                    '[data-test="absence-group-2"]',
                ) as HTMLInputElement
            ).checked,
        ).toBe(true);
        await expectNoAxeViolations(container);
    });
});
