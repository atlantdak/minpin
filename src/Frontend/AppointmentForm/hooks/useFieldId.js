import { useState } from 'preact/hooks';

let count = 0;

/**
 * DOM id that stays the same for the life of the field and is unique on the page.
 * Several forms may be placed on one page, and each is a separate Preact root, so
 * useId() would repeat itself between them.
 */
export function useFieldId() {
  const [id] = useState(() => { count += 1; return `baf-field-${count}`; });
  return id;
}
