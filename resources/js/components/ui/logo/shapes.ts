/** The faces of the church logo (ADR-0029); each has a design token `--logo-<part>`. */
export const logoParts = ['wall', 'wall-shade', 'roof', 'roof-shade', 'opening', 'cross'] as const;

export type LogoPart = (typeof logoParts)[number];

// Written out in full so that Tailwind finds every class.
const classes: Record<LogoPart, string> = {
    wall: 'fill-logo-wall stroke-logo-wall',
    'wall-shade': 'fill-logo-wall-shade stroke-logo-wall-shade',
    roof: 'fill-logo-roof stroke-logo-roof',
    'roof-shade': 'fill-logo-roof-shade stroke-logo-roof-shade',
    opening: 'fill-logo-opening stroke-logo-opening',
    cross: 'fill-none stroke-logo-cross',
};

export function isLogoPart(part: string): part is LogoPart {
    return (logoParts as readonly string[]).includes(part);
}

/** The token classes of one face; an unknown name is an error in shapes.json. */
export function partClass(part: string): string {
    if (!isLogoPart(part)) {
        throw new Error(`shapes.json names an unknown logo part '${part}'.`);
    }

    return classes[part];
}

export function viewBox(box: number[]): string {
    if (box.length !== 4) {
        throw new Error('shapes.json needs a viewBox of four numbers.');
    }

    return box.join(' ');
}
