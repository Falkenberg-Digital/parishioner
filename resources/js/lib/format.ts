import { page } from '@inertiajs/svelte';

/**
 * How dates and times are written (ADR-0038 item 4), as every page receives it: the formatting
 * locale (language and the tenant's region), the tenant's time zone, its date order and the first
 * day of the week (1 = Monday to 7 = Sunday). The browser's own time zone is never used.
 */
export type Formatting = {
    locale: string;
    timeZone: string;
    dateOrder: 'locale' | 'dmy' | 'mdy' | 'ymd';
    weekStart: number;
};

/** The formatting context of the current page. */
export function formatting(): Formatting {
    return page.props.formatting;
}

/**
 * One formatter per locale and options: building an Intl.DateTimeFormat is costly, and a page such
 * as the year view writes the same day and month names hundreds of times.
 */
const formatters = new Map<string, Intl.DateTimeFormat>();

function dateTimeFormat(
    locale: string,
    options: Intl.DateTimeFormatOptions,
): Intl.DateTimeFormat {
    const key = `${locale}|${JSON.stringify(options)}`;
    let formatter = formatters.get(key);
    if (formatter === undefined) {
        formatter = new Intl.DateTimeFormat(locale, options);
        formatters.set(key, formatter);
    }

    return formatter;
}

const orders = {
    dmy: ['day', 'month', 'year'],
    mdy: ['month', 'day', 'year'],
    ymd: ['year', 'month', 'day'],
} as const;

/** The date of an instant in Unix seconds, in the tenant's zone and date order. */
export function formatDate(seconds: number, format: Formatting): string {
    const date = new Date(seconds * 1000);
    if (format.dateOrder === 'locale') {
        return dateTimeFormat(format.locale, {
            dateStyle: 'medium',
            timeZone: format.timeZone,
        }).format(date);
    }

    // Numeric parts in the tenant's order, joined by the separator the locale uses.
    const parts = dateTimeFormat(format.locale, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: format.timeZone,
    }).formatToParts(date);
    const separator =
        parts.find((part) => part.type === 'literal')?.value ?? '.';
    const value = (type: string) =>
        parts.find((part) => part.type === type)?.value ?? '';

    return orders[format.dateOrder].map(value).join(separator);
}

/**
 * A period of local days `YYYY-MM-DD`, written once: the month and the year that both ends share
 * are written at the end only, as in 07.–13.12.2026.
 */
export function formatDayRange(
    first: string,
    last: string,
    format: Formatting,
): string {
    const noon = (day: string) => new Date(`${day}T12:00:00Z`);
    if (format.dateOrder === 'locale') {
        return dateTimeFormat(format.locale, {
            dateStyle: 'medium',
            timeZone: 'UTC',
        }).formatRange(noon(first), noon(last));
    }
    const utc = { ...format, timeZone: 'UTC' };
    const whole = (day: string) => formatDate(noon(day).getTime() / 1000, utc);
    if (first === last) {
        return whole(first);
    }
    if (format.dateOrder !== 'dmy') {
        return `${whole(first)} – ${whole(last)}`;
    }
    const separator = whole(first).slice(2, 3);
    const day = first.slice(8, 10);
    if (first.slice(0, 7) === last.slice(0, 7)) {
        return `${day}${separator}–${whole(last)}`;
    }
    if (first.slice(0, 4) === last.slice(0, 4)) {
        return `${day}${separator}${first.slice(5, 7)}${separator}–${whole(last)}`;
    }

    return `${whole(first)}–${whole(last)}`;
}

/** The time of day of an instant in Unix seconds, in the tenant's zone. */
export function formatTime(seconds: number, format: Formatting): string {
    return dateTimeFormat(format.locale, {
        timeStyle: 'short',
        timeZone: format.timeZone,
    }).format(new Date(seconds * 1000));
}

/** Date and time of an instant in Unix seconds, in the tenant's zone and date order. */
export function formatDateTime(seconds: number, format: Formatting): string {
    if (format.dateOrder === 'locale') {
        return dateTimeFormat(format.locale, {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: format.timeZone,
        }).format(new Date(seconds * 1000));
    }

    return `${formatDate(seconds, format)} ${formatTime(seconds, format)}`;
}

/** The days of the week in the tenant's order, as numbers 1 = Monday to 7 = Sunday. */
export function weekDays(format: Formatting): number[] {
    return Array.from(
        { length: 7 },
        (_, index) => ((format.weekStart - 1 + index) % 7) + 1,
    );
}

/** The name of a day of the week, 1 = Monday to 7 = Sunday, in the formatting locale. */
export function weekDayName(day: number, format: Formatting): string {
    // 5 January 2026 was a Monday.
    return dateTimeFormat(format.locale, {
        weekday: 'long',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2026, 0, 4 + day, 12)));
}

/** The short name of a day of the week, 1 = Monday to 7 = Sunday, in the formatting locale. */
export function weekDayShort(day: number, format: Formatting): string {
    return dateTimeFormat(format.locale, {
        weekday: 'short',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2026, 0, 4 + day, 12)));
}

/** A month and its year, month 1 = January, in the formatting locale. */
export function monthName(
    year: number,
    month: number,
    format: Formatting,
): string {
    return dateTimeFormat(format.locale, {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month - 1, 15, 12)));
}

/** The name of a month alone, as the head of its column in the year view. */
export function monthOnly(month: number, format: Formatting): string {
    return dateTimeFormat(format.locale, {
        month: 'long',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2026, month - 1, 15, 12)));
}

/** A file size in the formatting locale: bytes under a kilobyte, then KB and MB of 1,024 (ADR-0053). */
export function formatBytes(bytes: number, format: Formatting): string {
    const units = [
        ['byte', 1],
        ['kilobyte', 1024],
        ['megabyte', 1024 * 1024],
    ] as const;
    const [unit, size] =
        units.findLast(([, step]) => bytes >= step) ?? units[0];

    return new Intl.NumberFormat(format.locale, {
        style: 'unit',
        unit,
        unitDisplay: 'short',
        maximumFractionDigits: unit === 'byte' ? 0 : 1,
    }).format(bytes / size);
}
