import { describe, expect, it } from 'vitest';
import { displayVersion } from './version';

describe('the version in the sidebar footer @NFR-OPS-011', () => {
    it('shows a tagged release as its number @NFR-OPS-011', () => {
        expect(displayVersion('1.0')).toBe('1.0');
        expect(displayVersion('1.0.2')).toBe('1.0.2');
    });

    it('shows a build after a tag with its commit in brackets @NFR-OPS-011', () => {
        expect(displayVersion('1.0+4.a1b2c3d')).toBe('1.0+4 (a1b2c3d)');
        expect(displayVersion('0.0+812.a1b2c3d')).toBe('0.0+812 (a1b2c3d)');
    });

    it('has no number for a development checkout @NFR-OPS-011', () => {
        expect(displayVersion('development')).toBeNull();
    });
});
