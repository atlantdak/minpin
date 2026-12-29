// Multi-line text setting with a character counter.
import * as React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { smsSize } from '../lib/smsSize';
import { FieldShell, fieldIds, controlAria } from './FieldShell';
import { asText, type SettingsFieldProps } from './types';

/** How long the SMS gets with the values of the sample booking: every part is paid for. */
function SmsCount({ id, text, samples }: { id: string; text: string; samples: Record<string, string> }) {
  const { characters, parts, unicode } = smsSize(text.replace(/\{([\w-]+)\}/g, (tag, name) => samples[name.toLowerCase()] ?? tag));
  return (
    <p className="field__help set-help" id={id}>
      {sprintf(
        /* translators: 1: number of SMS parts, 2: number of characters. */
        _n('%1$d SMS part, %2$d characters with the sample booking.', '%1$d SMS parts, %2$d characters with the sample booking.', parts, 'minpin'),
        parts,
        characters,
      )}
      {unicode ? ` ${__('It has characters outside the basic SMS alphabet, so a part holds up to 70 characters, not 160.', 'minpin')}` : null}
    </p>
  );
}

/** The tags of the text and what each becomes in the sample booking. */
function SmsTags({ samples }: { samples: Record<string, string> }) {
  return (
    <details className="set-tags">
      <summary>{__('Tags for this text', 'minpin')}</summary>
      <dl>
        {Object.entries(samples).map(([tag, value]) => (
          <div key={tag}>
            <dt className="mono">{`{${tag}}`}</dt>
            <dd>{value || '–'}</dd>
          </div>
        ))}
      </dl>
    </details>
  );
}

export function TextareaField({ field, value, onChange, onBlur, error, changed, idPrefix, hideReadOnlyNote }: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const text = asText(value);
  const aria = controlAria(ids, field, error);
  const countId = `${ids.control}-sms`;
  if (field.sms_samples) aria['aria-describedby'] = [aria['aria-describedby'], countId].filter(Boolean).join(' ');
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} hideReadOnlyNote={hideReadOnlyNote} full>
      <textarea
        id={ids.control}
        rows={3}
        className={error ? 'bk-textarea bk-input--error' : 'bk-textarea'}
        value={text}
        placeholder={field.placeholder ?? field.fallback ?? ''}
        maxLength={field.max_length ?? undefined}
        disabled={field.read_only}
        aria-required={field.required || undefined}
        {...aria}
        onChange={(e) => onChange((e.target as HTMLTextAreaElement).value)}
        onBlur={onBlur}
      />
      {field.max_length ? (
        <span className="set-count" aria-hidden="true">
          {text.length} / {field.max_length}
        </span>
      ) : null}
      {field.sms_samples ? <SmsCount id={countId} text={text} samples={field.sms_samples} /> : null}
      {field.sms_samples ? <SmsTags samples={field.sms_samples} /> : null}
    </FieldShell>
  );
}
