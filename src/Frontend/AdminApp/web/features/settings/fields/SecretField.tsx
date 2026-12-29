// A write-only key. A saved one is a mask with "Replace" and "Remove"; a new one
// is typed into a password field. The field is uncontrolled: a typed key goes to
// onChange (the screen keeps it out of the draft) and never into the markup.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Button } from '@web/components/ui/Button';
import { IconAlertTriangle } from '@web/components/ui/Icons';
import { SECRET_ENTERED } from '../lib/secrets';
import { FieldShell, fieldIds, controlAria } from './FieldShell';
import { asText, type SettingsFieldProps } from './types';

export function SecretField({ field, value, savedValue, onChange, onBlur, error, changed, idPrefix, hideReadOnlyNote }: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const saved = asText(savedValue);
  const [open, setOpen] = React.useState(false);
  // A new number gives a new, empty input.
  const [round, setRound] = React.useState(0);
  // The owner cleared the input: the value is the saved one again, the input stays.
  const emptied = React.useRef(false);
  const box = React.useRef<HTMLDivElement>(null);
  const wantFocus = React.useRef<'input' | 'button' | null>(null);

  const entered = value === SECRET_ENTERED;
  const removing = changed && !entered;
  // Discard and a successful save bring the saved value back: forget what was typed.
  const before = React.useRef({ changed, saved });
  React.useEffect(() => {
    const same = before.current.changed === changed && before.current.saved === saved;
    before.current = { changed, saved };
    if (same || changed || emptied.current) return;
    setOpen(false);
    setRound((n) => n + 1);
  }, [changed, saved]);

  React.useLayoutEffect(() => {
    if (!wantFocus.current) return;
    box.current?.querySelector<HTMLElement>(wantFocus.current)?.focus();
    wantFocus.current = null;
  });

  const show = (next: boolean, nextValue?: string) => {
    emptied.current = false;
    wantFocus.current = next ? 'input' : 'button';
    setOpen(next);
    if (nextValue !== undefined) onChange(nextValue);
  };

  const showInput = !field.read_only && (open || Boolean(error) || (saved === '' && !entered));
  const action = (text: string, onClick: () => void) => (
    <Button
      variant="outline"
      size="sm"
      /* translators: 1: an action, e.g. "Replace", 2: the name of a key. */
      aria-label={sprintf(__('%1$s: %2$s', 'minpin'), text, field.label)}
      onClick={onClick}
    >
      {text}
    </Button>
  );
  const keep = saved !== '' && (changed || !error) ? action(__('Keep the saved key', 'minpin'), () => show(false, saved)) : null;

  let body: React.ReactNode;
  if (showInput) {
    body = (
      <>
        <input
          key={round}
          id={ids.control}
          type="password"
          className={error ? 'bk-input bk-input--error mono' : 'bk-input mono'}
          placeholder={field.placeholder ?? ''}
          autoComplete="new-password"
          autoCapitalize="off"
          spellCheck={false}
          data-1p-ignore=""
          data-lpignore="true"
          {...controlAria(ids, field, error)}
          onInput={(e) => {
            const text = (e.target as HTMLInputElement).value.trim();
            emptied.current = text === '';
            setOpen(true);
            onChange(text === '' ? saved : text);
          }}
          onBlur={onBlur}
        />
        {keep}
      </>
    );
  } else if (entered) {
    body = (
      <>
        <span className="set-secret__state">{__('A new key is entered, not saved yet.', 'minpin')}</span>
        {action(__('Enter again', 'minpin'), () => show(true, saved))}
        {keep}
      </>
    );
  } else if (removing) {
    body = (
      <>
        <span className="set-secret__state">{__('The saved key will be deleted when you save.', 'minpin')}</span>
        {keep}
      </>
    );
  } else {
    body = (
      <>
        <span className="set-secret__mask mono">
          <span aria-hidden="true">{saved}</span>
          <span className="visually-hidden">{saved ? __('A key is saved', 'minpin') : __('No key', 'minpin')}</span>
        </span>
        {field.read_only ? null : (
          <>
            {action(__('Replace', 'minpin'), () => show(true))}
            {action(__('Remove', 'minpin'), () => show(false, ''))}
          </>
        )}
      </>
    );
  }

  return (
    <FieldShell
      field={field}
      ids={ids}
      changed={changed}
      error={error}
      hideReadOnlyNote={hideReadOnlyNote}
      labelMode={showInput ? 'for' : 'heading'}
      full
    >
      <div className="set-secret" ref={box} role={showInput ? undefined : 'group'} aria-labelledby={showInput ? undefined : ids.label}>
        {body}
      </div>
      {field.unprotected ? (
        <p className="set-note set-note--warn">
          <IconAlertTriangle size={16} />
          <span>{__('This server cannot encrypt keys: the key is stored in the database as plain text. Ask your hosting provider to turn on the OpenSSL extension of PHP, then enter the key again.', 'minpin')}</span>
        </p>
      ) : null}
    </FieldShell>
  );
}
