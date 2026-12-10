import { createHmac } from 'node:crypto';

/**
 * The base32 keys of the administrators' second factors, as `EndToEndSeeder::ADMINISTRATORS` enrols
 * them: one each, because a used code is remembered by the code alone.
 */
export const KEYS = {
    'e2e-admin': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5CQ',
    'e2e-admin-documents': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AA',
    'e2e-admin-lists': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AB',
    'e2e-admin-lights': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AC',
    'e2e-admin-personal': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AD',
    'e2e-admin-calendar': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AE',
    'e2e-admin-calendar-copy': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AF',
    'e2e-admin-shell': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AG',
    'e2e-admin-calendar-month': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AH',
    'e2e-admin-calendar-day': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AI',
    'e2e-admin-calendar-year': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AJ',
    'e2e-admin-colours': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AK',
    'e2e-admin-print': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AL',
    'e2e-admin-m3': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AM',
    'e2e-admin-m4': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AN',
    'e2e-admin-m5': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AP',
    'e2e-admin-shell-third': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AO',
    'e2e-admin-shell-fourth': 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5AQ',
} as const;

function base32(text: string): Buffer {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const character of text) {
        bits += alphabet.indexOf(character).toString(2).padStart(5, '0');
    }
    const bytes: number[] = [];
    for (let at = 0; at + 8 <= bits.length; at += 8) {
        bytes.push(parseInt(bits.slice(at, at + 8), 2));
    }

    return Buffer.from(bytes);
}

/** The six-digit code of RFC 6238 (SHA-1, 30 seconds) of an administrator for the given moment. */
export function totp(
    username: keyof typeof KEYS = 'e2e-admin',
    at: number = Date.now(),
): string {
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(at / 30_000)));
    const digest = createHmac('sha1', base32(KEYS[username]))
        .update(counter)
        .digest();
    const offset = digest[digest.length - 1] & 0x0f;
    const code = (digest.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;

    return code.toString().padStart(6, '0');
}
