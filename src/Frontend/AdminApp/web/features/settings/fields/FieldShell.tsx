// The frame around one settings field: label (with the "changed" dot), help,
// notes, the read-only line and the error. Ids are shared with the control so
// label[for], aria-describedby and aria-invalid line up.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingField } from '@core/schemas/settings.schema';
import { IconAlertCircle, IconAlertTriangle, IconInfo } from '@web/components/ui/Icons';

export interface FieldIds {
  control: string;
  label: string;
  help: string;
  error: string;
  /** id of this field's own read-only note (FieldShell prints it at this id). */
  readOnly: string;
}

export function fieldIds(idPrefix: string, key: string): FieldIds {
  const control = `${idPrefix}-${key}`;
  return { control, label: `${control}-label`, help: `${control}-help`, error: `${control}-error`, readOnly: `${control}-readonly` };
}

export interface DescribedByOptions {
  /** This field's own read-only note is suppressed — a card prints one note for the whole card instead (DateTimeCard). */
  hideReadOnlyNote?: boolean;
  /** id of that card-level note, pointed at instead of the field's own when hideReadOnlyNote is set. */
  readOnlyId?: string;
}

/** aria-describedby for the control: its help, its error, and the reason it is read-only, whichever are shown. */
export function describedByOf(
  ids: FieldIds,
  field: SettingField,
  error?: string | null,
  opts: DescribedByOptions = {},
): string | undefined {
  const readOnlyId = !field.read_only ? null : opts.hideReadOnlyNote ? (opts.readOnlyId ?? null) : ids.readOnly;
  const parts = [field.help ? ids.help : null, error ? ids.error : null, readOnlyId].filter(Boolean);
  return parts.length ? parts.join(' ') : undefined;
}

/** Attributes every control of a field carries. */
export function controlAria(ids: FieldIds, field: SettingField, error?: string | null, opts: DescribedByOptions = {}) {
  return {
    'aria-invalid': error ? ('true' as const) : undefined,
    'aria-describedby': describedByOf(ids, field, error, opts),
  };
}

export function ChangedDot() {
  const title = __('Changed, not saved yet', 'minpin');
  return <span className="set-chg" title={title} aria-hidden="true" />;
}

export function FieldError({ id, message }: { id: string; message: string }) {
  return (
    <p className="field__error set-err" id={id} role="alert">
      <IconAlertCircle size={14} />
      <span>{message}</span>
    </p>
  );
}

export interface FieldShellProps {
  field: SettingField;
  ids: FieldIds;
  changed: boolean;
  error?: string | null;
  hideReadOnlyNote?: boolean;
  /** Keep the label for screen readers only: a card heading already says it. */
  hideLabel?: boolean;
  /**
   * How the field label is drawn: `for` — <label for=control>; `heading` — a
   * plain labelled text (a radiogroup or a list points at it by id); `none` —
   * the control draws its own label (toggle).
   */
  labelMode?: 'for' | 'heading' | 'none';
  /** Print `help` under the control (the toggle prints it inside itself). */
  showHelp?: boolean;
  /** Take the whole row of the two-column card body. */
  full?: boolean;
  children: React.ReactNode;
}

export function FieldShell({
  field,
  ids,
  changed,
  error,
  hideReadOnlyNote = false,
  hideLabel = false,
  labelMode = 'for',
  showHelp = true,
  full = false,
  children,
}: FieldShellProps) {
  const labelBody = (
    <>
      {field.label}
      {changed ? <ChangedDot /> : null}
    </>
  );
  const labelClass = hideLabel ? 'visually-hidden' : 'field__label set-field__label';
  return (
    <div className={full ? 'field field--full set-field' : 'field set-field'}>
      {labelMode === 'for' ? (
        <label className={labelClass} id={ids.label} htmlFor={ids.control}>
          {labelBody}
        </label>
      ) : null}
      {labelMode === 'heading' ? (
        <span className={labelClass} id={ids.label}>
          {labelBody}
        </span>
      ) : null}
      {children}
      {error ? <FieldError id={ids.error} message={error} /> : null}
      {showHelp && field.help ? (
        <p className="field__help set-help" id={ids.help}>
          {field.help}
        </p>
      ) : null}
      {field.warning ? (
        <p className="set-note set-note--warn">
          <IconAlertTriangle size={16} />
          <span>{field.warning}</span>
        </p>
      ) : null}
      {changed && field.change_warning ? (
        <p className="set-note set-note--info">
          <IconInfo size={16} />
          <span>{field.change_warning}</span>
        </p>
      ) : null}
      {field.read_only && !hideReadOnlyNote ? (
        <p className="field__help set-help" id={ids.readOnly}>{__('Only a site administrator can change this.', 'minpin')}</p>
      ) : null}
    </div>
  );
}
