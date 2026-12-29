/**
 * Generates a cryptographically random v4 UUID for use as an Idempotency-Key header.
 *
 * Uses `crypto.randomUUID()` (available in all modern browsers and Node ≥ 14.17).
 * Falls back to a Math.random-based v4 UUID for environments lacking subtle crypto.
 */
export function generateIdempotencyKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  // Fallback for older environments (e.g. test runner without subtle crypto)
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    const v = c === 'x' ? r : (r & 0x3) | 0x8;
    return v.toString(16);
  });
}
