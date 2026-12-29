// A text of an email is '' while it is the standard one; the field shows that
// text, so the owner edits it instead of an empty box.

/**
 * A field the owner has just cleared. '' would bring the standard text back
 * under the caret; a blank draft shows an empty field and does not pass the
 * check (validateEmails). It never reaches the server.
 */
const CLEARED = ' ';

export function shownText(value: string, fallback: string): string {
  if (value === '') return fallback;
  return value === CLEARED ? '' : value;
}

export function storedText(shown: string, fallback: string): string {
  if (shown === fallback) return '';
  return shown === '' ? CLEARED : shown;
}
