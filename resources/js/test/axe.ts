import axe from 'axe-core';
import { expect } from 'vitest';

/**
 * Runs axe on a rendered component (guardrail U5). Colour contrast needs a layout engine and is
 * checked on the design gallery in the end-to-end suite instead (U4, U6).
 */
export async function expectNoAxeViolations(
    container: Element,
    /** Rules a third-party component breaks; name the component and the reason at the call. */
    ignore: string[] = [],
): Promise<void> {
    const rules: axe.RuleObject = {
        'color-contrast': { enabled: false },
        // A component rendered alone is not a whole page.
        region: { enabled: false },
    };
    for (const rule of ignore) {
        rules[rule] = { enabled: false };
    }
    const results = await axe.run(container, { rules });
    const summary = results.violations.map(
        (violation) =>
            `${violation.id}: ${violation.help} (${violation.nodes.map((node) => node.target.join(' ')).join(', ')})`,
    );

    expect(summary).toEqual([]);
}
