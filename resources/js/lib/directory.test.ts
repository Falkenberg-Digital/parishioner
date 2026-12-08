import { describe, expect, it } from 'vitest';
import {
    directoryAddress,
    groupMail,
    phonesOf,
    telLink,
    type DirectoryState,
} from './directory';

const plain: DirectoryState = {
    view: 'alphabetical',
    sort: 'last_name',
    descending: false,
    group: null,
    size: 50,
    open: [],
    page: 1,
    narrowing: null,
};

describe('the address of a directory view', () => {
    it('leaves out every default @FR-DIR-016', () => {
        expect(directoryAddress(plain)).toBe('/people');
    });

    it('holds the view, its order, its page and its open groups @FR-DIR-013 @FR-DIR-018 @FR-DIR-022', () => {
        expect(
            directoryAddress({
                view: 'grouped',
                sort: 'function',
                descending: true,
                group: 4,
                size: 100,
                open: [9, 2],
                page: 3,
                narrowing: null,
            }),
        ).toBe(
            '/people?view=grouped&sort=function&desc=1&group=4&page=3&size=100&open=2%2C9',
        );
    });

    it('carries a narrowing only as its opaque key, never the typed text @FR-DIR-019 @FR-DIR-034', () => {
        const address = directoryAddress({
            ...plain,
            narrowing: 'a1b2c3d4e5f6',
        });

        expect(address).toBe('/people?n=a1b2c3d4e5f6');
    });
});

describe('contact links', () => {
    it('writes every address of a group as a blind copy @FR-DIR-014', () => {
        expect(groupMail(['a@example.ch', 'b+c@example.ch'])).toBe(
            'mailto:?bcc=a%40example.ch,b%2Bc%40example.ch',
        );
    });

    it('lists the phone numbers that are set in their fixed order @FR-DIR-002', () => {
        expect(phonesOf(null)).toEqual([]);
        expect(
            phonesOf({
                businessPhone: null,
                privatePhone: '061 111 11 11',
                businessMobile: '',
                privateMobile: '079 222 22 22',
                emails: [],
            }),
        ).toEqual([
            { kind: 'privatePhone', number: '061 111 11 11' },
            { kind: 'privateMobile', number: '079 222 22 22' },
        ]);
    });

    it('dials a number without its separators', () => {
        expect(telLink('+41 (0)79 123/45.67-8')).toBe('tel:+4107912345678');
    });
});
