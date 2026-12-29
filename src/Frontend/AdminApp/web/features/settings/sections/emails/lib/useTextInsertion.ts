// Inserting a placeholder into a text field: where the caret was, or at the
// end of a field nobody has touched. The focus goes back to the field.
import { useCallback, useRef, type RefObject } from 'react';
import { insertAtCursor, insertParagraph } from './insertAtCursor';

type TextControl = HTMLInputElement | HTMLTextAreaElement;

export function useTextInsertion<T extends TextControl>(control: RefObject<T>, value: string, onChange: (value: string) => void) {
  const caret = useRef<[number, number] | null>(null);

  const remember = useCallback(() => {
    const el = control.current;
    if (el) caret.current = [el.selectionStart ?? el.value.length, el.selectionEnd ?? el.value.length];
  }, [control]);

  const insert = (token: string, asParagraph = false) => {
    // A browser that does not move the focus to a clicked button: no blur yet.
    if (document.activeElement === control.current) remember();
    const [start, end] = caret.current ?? [value.length, value.length];
    const next = (asParagraph ? insertParagraph : insertAtCursor)(value, start, end, token);
    caret.current = [next.caret, next.caret];
    onChange(next.value);
    // After the menu has returned the focus to its own button.
    setTimeout(() => {
      const el = control.current;
      if (!el) return;
      el.focus();
      el.setSelectionRange(next.caret, next.caret);
    }, 0);
  };

  return { insert, remember };
}
