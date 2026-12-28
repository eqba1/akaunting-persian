import { createHmac } from 'node:crypto';

/** RFC 4648 base32 decoding. */
function base32(secret: string): Buffer {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const char of secret.replace(/\s+/g, '').toUpperCase()) {
        const index = alphabet.indexOf(char);
        if (index < 0) throw new Error(`invalid base32 character ${char}`);
        bits += index.toString(2).padStart(5, '0');
    }
    const bytes = [];
    for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
    return Buffer.from(bytes);
}

/** RFC 6238 TOTP: HMAC-SHA1, 30-second steps, 6 digits — what Google Authenticator computes. */
export function totp(secret: string, unixSeconds: number): string {
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(unixSeconds / 30)));
    const hash = createHmac('sha1', base32(secret)).update(counter).digest();
    const offset = hash[hash.length - 1] & 0x0f;
    const value = hash.readUInt32BE(offset) & 0x7fffffff;
    return String(value % 1_000_000).padStart(6, '0');
}
