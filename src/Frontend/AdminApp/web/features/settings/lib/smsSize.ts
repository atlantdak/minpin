// How many parts a text message takes. A message in the basic alphabet (GSM-7) has
// 160 characters, one with any other character (UCS-2) has 70; a longer one is cut
// into parts of 153 or 67. A character that takes two places is never cut in half.
const BASIC = new Set(
  '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà',
);
/** Also in GSM-7, but each takes two places. */
const DOUBLE = new Set('^{}\\[~]|€');

export interface SmsSize {
  characters: number;
  parts: number;
  unicode: boolean;
}

export function smsSize(text: string): SmsSize {
  const chars = Array.from(text);
  const unicode = chars.some((c) => !BASIC.has(c) && !DOUBLE.has(c));
  const places = chars.map((c) => (unicode ? c.length : DOUBLE.has(c) ? 2 : 1));
  const total = places.reduce((sum, n) => sum + n, 0);
  if (total <= (unicode ? 70 : 160)) return { characters: total, parts: total === 0 ? 0 : 1, unicode };

  const room = unicode ? 67 : 153;
  let parts = 1;
  let used = 0;
  for (const n of places) {
    if (used + n > room) {
      parts += 1;
      used = 0;
    }
    used += n;
  }
  return { characters: total, parts, unicode };
}
