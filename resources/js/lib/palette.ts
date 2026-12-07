// The colours offered for what an administrator colours freely, such as a room or a holiday
// (ADR-0047 item 8: stored as #rrggbb). Row by row, as the swatches are laid out: the first
// swatch of a row is a neutral one, then eight hues in one shade. The literals are data that is
// stored, not interface colours, so they stay outside tokens.css on purpose.

export const hues = [
    'red',
    'orange',
    'yellow',
    'green',
    'teal',
    'blue',
    'violet',
    'pink',
] as const;

export type Hue = (typeof hues)[number];
export type Neutral = 'none' | 'white' | 'light_grey' | 'grey' | 'black';

export type Row = {
    shade: 'lightest' | 'light' | 'medium' | 'dark' | 'darkest';
    neutral: { name: Neutral; value: string };
    colours: string[];
};

// One line per shade: the neutral swatch first, then the eight hues. A line carries its marker.
const lines: Record<Row['shade'], string> = {
    lightest: '#edb6b6 #edcfb6 #ede2b6 #b6edbf #b6ede8 #b6cded #cdb6ed #edb6da', // token-literal-ok
    light: '#e07b7b #e0aa7b #e0cc7b #7be08c #7be0d8 #7ba5e0 #a57be0 #e07bbe', // token-literal-ok
    medium: '#d03939 #d08039 #d0b239 #39d052 #39d0c4 #3978d0 #7839d0 #d0399e', // token-literal-ok
    dark: '#9d2525 #9d5d25 #9d8525 #259d39 #259d93 #25579d #57259d #9d2575', // token-literal-ok
    darkest: '#691c1c #69401c #69591c #1c6929 #1c6962 #1c3c69 #3c1c69 #691c4f', // token-literal-ok
};

const neutrals: Record<Row['shade'], { name: Neutral; value: string }> = {
    lightest: { name: 'none', value: '' },
    light: { name: 'white', value: '#ffffff' }, // token-literal-ok
    medium: { name: 'light_grey', value: '#c4c4c4' }, // token-literal-ok
    dark: { name: 'grey', value: '#7a7a7a' }, // token-literal-ok
    darkest: { name: 'black', value: '#111111' }, // token-literal-ok
};

export const rows: Row[] = (Object.keys(lines) as Row['shade'][]).map(
    (shade) => ({
        shade,
        neutral: neutrals[shade],
        colours: lines[shade].split(' '),
    }),
);

export type Swatch = { value: string; hue: Hue | null; row: Row };

/** The swatches in the order of the grid; `hue` is null for the neutral ones. */
export function swatches(): Swatch[] {
    return rows.flatMap((row) => [
        { value: row.neutral.value, hue: null, row },
        ...row.colours.map((value, index) => ({
            value,
            hue: hues[index],
            row,
        })),
    ]);
}

/** Whether a stored colour is one of the swatches. */
export function offered(value: string): boolean {
    return swatches().some((swatch) => swatch.value === value.toLowerCase());
}
