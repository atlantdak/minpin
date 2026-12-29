// Checks of the {placeholders} in the texts of an email, and their fixes.
// They are notes, not errors: an email with a typo can still be saved.
import type { EmailCatalog, EmailCatalogItem, EmailPlaceholder } from '@core/schemas/emails.schema';
import { TEXT_PARTS, type TextPart } from '../emailStatus';

export const DETAILS_TAG = 'reservations_details';
export const CANCEL_TAG = 'cancelation_details';

/** How far a typo may be from the placeholder it is taken for. */
const MAX_TYPO_DISTANCE = 3;

export type EmailTexts = Record<TextPart, string>;

export type PlaceholderNote =
  /** Not a placeholder at all. */
  | { kind: 'unknown'; part: TextPart; tag: string; suggest: string | null }
  /** A placeholder that does nothing in this email, or outside the text. */
  | { kind: 'misplaced'; part: TextPart; tag: string; suggest: string | null }
  | { kind: 'two_cancels' }
  | { kind: 'no_details' };

/** Names in braces, each once, as the server finds them. */
export function tagsIn(text: string): string[] {
  return [...new Set(Array.from(text.matchAll(/\{([\w-]+)\}/g), (match) => match[1]))];
}

/** Placeholders that work in this part of the email. */
export function placeholdersFor(email: EmailCatalogItem, catalog: EmailCatalog, part: TextPart): EmailPlaceholder[] {
  return catalog.placeholders.filter((p) => email.placeholders.includes(p.tag) && (part === 'text' || !p.block));
}

export interface PlaceholderGroup {
  id: string;
  items: EmailPlaceholder[];
}

export function menuGroups(email: EmailCatalogItem, catalog: EmailCatalog, part: TextPart): PlaceholderGroup[] {
  const groups: PlaceholderGroup[] = [];
  for (const item of placeholdersFor(email, catalog, part)) {
    const group = groups.find((g) => g.id === item.group);
    if (group) group.items.push(item);
    else groups.push({ id: item.group, items: [item] });
  }
  return groups;
}

/** Levenshtein distance. */
function distance(a: string, b: string): number {
  let row = Array.from({ length: b.length + 1 }, (_, i) => i);
  for (let i = 1; i <= a.length; i += 1) {
    const next = [i];
    for (let j = 1; j <= b.length; j += 1) {
      next[j] = Math.min(row[j] + 1, next[j - 1] + 1, row[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    }
    row = next;
  }
  return row[b.length];
}

function closest(tag: string, allowed: string[]): string | null {
  let best: string | null = null;
  let bestDistance = MAX_TYPO_DISTANCE + 1;
  for (const candidate of allowed) {
    const d = distance(tag, candidate);
    if (d < bestDistance) [best, bestDistance] = [candidate, d];
  }
  return best;
}

const hasTag = (text: string, tag: string) => tagsIn(text).some((t) => t.toLowerCase() === tag);

export function placeholderNotes(
  email: EmailCatalogItem,
  texts: EmailTexts,
  catalog: EmailCatalog,
  /** The email has the "Cancel booking" button. */
  buttonShown: boolean,
): PlaceholderNote[] {
  const known = catalog.placeholders.map((p) => p.tag);
  const notes: PlaceholderNote[] = [];
  for (const part of TEXT_PARTS) {
    const allowed = placeholdersFor(email, catalog, part).map((p) => p.tag);
    for (const tag of tagsIn(texts[part])) {
      const name = tag.toLowerCase();
      if (allowed.includes(name)) continue;
      if (known.includes(name)) notes.push({ kind: 'misplaced', part, tag, suggest: null });
      else notes.push({ kind: 'unknown', part, tag, suggest: closest(name, allowed) });
    }
  }
  if (buttonShown && hasTag(texts.text, CANCEL_TAG)) notes.push({ kind: 'two_cancels' });
  // After the visit nobody needs its time and place.
  if (email.timed !== 'after' && email.placeholders.includes(DETAILS_TAG) && !hasTag(texts.text, DETAILS_TAG)) notes.push({ kind: 'no_details' });
  return notes;
}

export function replaceTag(text: string, from: string, to: string): string {
  return text.split(`{${from}}`).join(`{${to}}`);
}

/** Without the placeholder; a paragraph it was alone in goes with it. */
export function removeTag(text: string, tag: string): string {
  return text
    .replace(new RegExp(`(^|\\n)\\s*\\{${tag}\\}[^\\S\\n]*(?=\\n|$)`, 'gi'), '$1')
    .replace(new RegExp(`[^\\S\\n]*\\{${tag}\\}`, 'gi'), '')
    .replace(/\n{3,}/g, '\n\n')
    .replace(/^\n+|\s+$/g, '');
}

export function wordCount(text: string): number {
  return (text.match(/\S+/g) ?? []).length;
}
