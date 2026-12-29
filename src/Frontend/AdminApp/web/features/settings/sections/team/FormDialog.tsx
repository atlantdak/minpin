// A dialog with one form: Cancel and Save, the server's reason when saving fails.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { IconAlertCircle } from '@web/components/ui/Icons';

export interface FormDialogProps {
  title: string;
  saveLabel: string;
  canSave: boolean;
  /** Closing afterwards is up to the caller. */
  save: () => Promise<void>;
  onClose: () => void;
  children: (saving: boolean) => React.ReactNode;
}

/** Mounted while open, so it always starts afresh. */
export function FormDialog({ title, saveLabel, canSave, save, onClose, children }: FormDialogProps) {
  const id = React.useId();
  const [saving, setSaving] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);
  const form = React.useRef<HTMLFormElement>(null);
  const firstField = React.useRef<HTMLElement | null>(null);
  // Before the dialog moves the focus into itself.
  React.useLayoutEffect(() => {
    firstField.current = form.current?.querySelector('input') ?? null;
  }, []);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!canSave || saving) return;
    setSaving(true);
    setError(null);
    try {
      await save();
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : String(failure));
      setSaving(false);
    }
  };

  return (
    <Dialog
      open
      onClose={() => {
        if (!saving) onClose();
      }}
      initialFocusRef={firstField}
      title={title}
      footer={
        <>
          <Button variant="outline" disabled={saving} onClick={onClose}>{__('Cancel', 'minpin')}</Button>
          <Button type="submit" form={id} loading={saving} disabled={!canSave}>{saveLabel}</Button>
        </>
      }
    >
      <form ref={form} id={id} className="team-form" noValidate onSubmit={(event) => void submit(event)}>
        {children(saving)}
        {error ? (
          <p className="set-note set-note--error" role="alert">
            <IconAlertCircle size={16} />
            <span>{error}</span>
          </p>
        ) : null}
      </form>
    </Dialog>
  );
}
