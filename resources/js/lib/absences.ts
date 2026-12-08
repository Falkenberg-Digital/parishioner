// The absence view (FR-ABS-009 to FR-ABS-012, FR-ABS-017, FR-ABS-018, ADR-0093 item 6): the weeks of
// a month calendar with their week numbers, the absences of each day once per person or every
// record, the rows of the yearly list, and the address that keeps the view's state.

/** An absence as the view receives it: ranges of local days `YYYY-MM-DD`, each inclusive. */
export type Absence = {
    id: number;
    person: number;
    name: string;
    group: number;
    type: number;
    typeName: string;
    ranges: [string, string][];
    keeps: boolean;
};

export type AbsenceState = {
    view: 'month' | 'year';
    month: string;
    year: string;
    groups: string;
    all: boolean;
    archived: boolean;
};

/** One entry of a day: a person with the types of the absences that cover the day. */
export type DayAbsence = {
    key: string;
    person: number;
    name: string;
    types: string[];
    absences: Absence[];
};

export type GridDay = { date: string; inMonth: boolean };
export type GridWeek = { week: number; days: GridDay[] };

const noon = (day: string): Date => new Date(`${day}T12:00:00Z`);
const iso = (date: Date): string => date.toISOString().slice(0, 10);

/** The day `count` days after a day, by the calendar. */
export function addDays(day: string, count: number): string {
    const date = noon(day);
    date.setUTCDate(date.getUTCDate() + count);

    return iso(date);
}

/** The ISO 8601 week number of a day. */
export function isoWeek(day: string): number {
    const date = noon(day);
    const weekday = (date.getUTCDay() + 6) % 7;
    date.setUTCDate(date.getUTCDate() - weekday + 3);
    const firstThursday = new Date(Date.UTC(date.getUTCFullYear(), 0, 4, 12));
    firstThursday.setUTCDate(
        firstThursday.getUTCDate() - ((firstThursday.getUTCDay() + 6) % 7) + 3,
    );

    return (
        1 + Math.round((date.getTime() - firstThursday.getTime()) / 604800000)
    );
}

/**
 * The weeks of a month `YYYY-MM` as rows of seven days, starting on the tenant's first day of the
 * week (1 = Monday to 7 = Sunday), each with the week number of its Thursday.
 */
export function monthGrid(month: string, weekStart: number): GridWeek[] {
    const first = `${month}-01`;
    const weekday = ((noon(first).getUTCDay() + 6) % 7) + 1;
    let day = addDays(first, -((weekday - weekStart + 7) % 7));
    const weeks: GridWeek[] = [];
    while (weeks.length === 0 || day.slice(0, 7) === month) {
        const days: GridDay[] = [];
        for (let index = 0; index < 7; index++) {
            days.push({ date: day, inMonth: day.slice(0, 7) === month });
            day = addDays(day, 1);
        }
        const thursday =
            days.find(
                (entry) => (noon(entry.date).getUTCDay() + 6) % 7 === 3,
            ) ?? days[0];
        weeks.push({ week: isoWeek(thursday.date), days });
    }

    return weeks;
}

/** Whether an absence covers a day. */
export function covers(absence: Absence, day: string): boolean {
    return absence.ranges.some(([first, last]) => first <= day && day <= last);
}

/**
 * The absences of a day: once per person with every type that covers the day, by name, or with
 * `all` one entry per record (FR-ABS-018).
 */
export function onDay(
    absences: readonly Absence[],
    day: string,
    all: boolean,
): DayAbsence[] {
    const covering = absences.filter((absence) => covers(absence, day));
    if (all) {
        return covering.map((absence) => ({
            key: `a${absence.id}`,
            person: absence.person,
            name: absence.name,
            types: [absence.typeName],
            absences: [absence],
        }));
    }
    const byPerson = new Map<number, DayAbsence>();
    for (const absence of covering) {
        const entry = byPerson.get(absence.person) ?? {
            key: `p${absence.person}`,
            person: absence.person,
            name: absence.name,
            types: [],
            absences: [],
        };
        if (!entry.types.includes(absence.typeName)) {
            entry.types.push(absence.typeName);
        }
        entry.absences.push(absence);
        byPerson.set(absence.person, entry);
    }

    return [...byPerson.values()].sort(
        (a, b) => a.name.localeCompare(b.name) || a.person - b.person,
    );
}

/** The ranges of a person's absences in one group within a year, by type, each clipped to the year. */
export function yearRow(
    absences: readonly Absence[],
    group: number,
    person: number,
    year: string,
): { type: string; ranges: [string, string][]; absences: Absence[] }[] {
    const byType = new Map<
        string,
        { type: string; ranges: [string, string][]; absences: Absence[] }
    >();
    for (const absence of absences) {
        if (absence.group !== group || absence.person !== person) {
            continue;
        }
        for (const [first, last] of absence.ranges) {
            if (last < `${year}-01-01` || first > `${year}-12-31`) {
                continue;
            }
            const entry = byType.get(absence.typeName) ?? {
                type: absence.typeName,
                ranges: [],
                absences: [],
            };
            entry.ranges.push([
                first < `${year}-01-01` ? `${year}-01-01` : first,
                last > `${year}-12-31` ? `${year}-12-31` : last,
            ]);
            if (!entry.absences.includes(absence)) {
                entry.absences.push(absence);
            }
            byType.set(absence.typeName, entry);
        }
    }

    return [...byType.values()]
        .map((entry) => ({
            ...entry,
            ranges: entry.ranges.sort((a, b) => a[0].localeCompare(b[0])),
        }))
        .sort(
            (a, b) =>
                a.ranges[0][0].localeCompare(b.ranges[0][0]) ||
                a.type.localeCompare(b.type),
        );
}

/** The address of the absence view; values that equal the default are left out. */
export function absencesAddress(
    state: AbsenceState,
    base = '/absences',
): string {
    const query = new URLSearchParams();
    if (state.view === 'year') {
        query.set('view', 'year');
        query.set('year', state.year);
    } else {
        query.set('month', state.month);
    }
    if (state.groups !== '') {
        query.set('groups', state.groups);
    }
    if (state.all) {
        query.set('all', '1');
    }
    if (state.archived) {
        query.set('archived', '1');
    }

    return `${base}?${query.toString()}`;
}

/** The month `YYYY-MM` that lies `step` months from a month. */
export function stepMonth(month: string, step: number): string {
    const [year, number] = month.split('-').map(Number);
    const index = year * 12 + (number - 1) + step;

    return `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`;
}
