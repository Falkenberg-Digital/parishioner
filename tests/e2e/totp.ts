import { createHmac } from 'node:crypto';

/** The base32 key of `e2e-admin`'s second factor, as `EndToEndSeeder::TOTP_KEY` enrols it. */
const KEY = 'KRSXG5CQMFZGS43IN5XGKZLSKRSXG5CQ';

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

/** The six-digit code of RFC 6238 (SHA-1, 30 seconds) for the given moment. */
export function totp(at: number = Date.now()): string {
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(at / 30_000)));
    const digest = createHmac('sha1', base32(KEY)).update(counter).digest();
    const offset = digest[digest.length - 1] & 0x0f;
    const code = (digest.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;

    return code.toString().padStart(6, '0');
}
