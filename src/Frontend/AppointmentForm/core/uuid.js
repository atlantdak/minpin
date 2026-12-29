/**
 * Generates a v4 UUID (36 chars).
 *
 * `crypto.randomUUID()` is only available in secure contexts (HTTPS, or `localhost`) per
 * the Web Crypto API spec — plain-HTTP dev/production sites (e.g. minpin.local) don't
 * qualify, and calling it there throws a TypeError. `crypto.getRandomValues()` has no such
 * restriction, so it is used as a fallback to hand-build a v4 UUID when `randomUUID` is
 * unavailable.
 */
export function generateUuid() {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  const bytes = new Uint8Array(16);
  crypto.getRandomValues(bytes);
  bytes[6] = (bytes[6] & 0x0f) | 0x40; // version 4
  bytes[8] = (bytes[8] & 0x3f) | 0x80; // variant 10
  const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
