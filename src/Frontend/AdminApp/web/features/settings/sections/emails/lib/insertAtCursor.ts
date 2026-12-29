export interface Insertion {
  value: string;
  /** Where the caret goes: right after what was inserted. */
  caret: number;
}

export function insertAtCursor(value: string, start: number, end: number, token: string): Insertion {
  const before = value.slice(0, start);
  return { value: before + token + value.slice(Math.max(start, end)), caret: before.length + token.length };
}

/** The same for a block (the booking card): it needs a paragraph of its own. */
export function insertParagraph(value: string, start: number, end: number, token: string): Insertion {
  const before = value.slice(0, start);
  const after = value.slice(Math.max(start, end));
  const missing = (have: string) => '\n'.repeat(Math.max(0, 2 - have.length));
  const lead = before === '' ? '' : missing(before.match(/\n*$/)![0]);
  const tail = after === '' ? '' : missing(after.match(/^\n*/)![0]);
  return {
    value: before + lead + token + tail + after,
    caret: before.length + lead.length + token.length,
  };
}
