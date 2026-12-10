/**
 * The version as the sidebar footer shows it (ADR-0107 item 5): `1.0+4.a1b2c3d` reads
 * `1.0+4 (a1b2c3d)`; a checkout that is not a release has none (null).
 */
export function displayVersion(version: string): string | null {
    if (version === 'development') {
        return null;
    }
    const [number, build] = version.split('+');
    if (build === undefined) {
        return number;
    }
    const [ahead, commit] = build.split('.');

    return `${number}+${ahead} (${commit})`;
}
