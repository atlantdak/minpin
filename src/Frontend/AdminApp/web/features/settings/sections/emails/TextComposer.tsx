// The text of an email: plain words with placeholders, and buttons that
// insert the ones used most.
import * as React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { EmailPlaceholder } from '@core/schemas/emails.schema';
import { IconPlus } from '@web/components/ui/Icons';
import { FieldShell, describedByOf, fieldIds } from '../../fields/FieldShell';
import type { EmailTextProps } from './EmailLineField';
import { placeholdersFor, wordCount } from './lib/placeholders';
import { useTextInsertion } from './lib/useTextInsertion';
import { PlaceholderMenu } from './PlaceholderMenu';

const quickTags = (): [tag: string, label: string][] => [
  ['customer_name', __('Customer name', 'minpin')],
  ['reservations_details', __('Booking details', 'minpin')],
  ['booking_total_price', __('Total price', 'minpin')],
];

export function TextComposer({
  field,
  text,
  onChange,
  onBlur,
  error,
  changed,
  idPrefix,
  email,
  catalog,
  children,
}: EmailTextProps & { children?: React.ReactNode }) {
  const ids = fieldIds(idPrefix, field.key);
  const hintId = `${ids.control}-hint`;
  const control = React.useRef<HTMLTextAreaElement>(null);
  const { insert, remember } = useTextInsertion(control, text, onChange);
  const available = placeholdersFor(email, catalog, 'text');
  // A block takes a paragraph of its own; the site link reads fine in a sentence.
  const pick = (p: EmailPlaceholder) => insert(`{${p.tag}}`, p.block && p.group === 'blocks');
  const words = wordCount(text);

  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} full>
      <div className={error ? 'em-composer is-error' : 'em-composer'}>
        <div className="em-composer__bar" role="group" aria-label={__('Insert into the text', 'minpin')}>
          <PlaceholderMenu
            email={email}
            catalog={catalog}
            part="text"
            align="start"
            trigger={
              <button type="button" className="em-chipbtn em-chipbtn--main" disabled={field.read_only}>
                <IconPlus size={14} />
                {__('Placeholder', 'minpin')}
              </button>
            }
            onPick={pick}
          />
          {quickTags().map(([tag, label]) => {
            const placeholder = available.find((p) => p.tag === tag);
            return placeholder ? (
              <button key={tag} type="button" className="em-chipbtn" disabled={field.read_only} onClick={() => pick(placeholder)}>
                {label}
              </button>
            ) : null;
          })}
        </div>
        <textarea
          ref={control}
          id={ids.control}
          rows={12}
          value={text}
          maxLength={field.max_length ?? undefined}
          disabled={field.read_only}
          aria-invalid={error ? 'true' : undefined}
          aria-describedby={[describedByOf(ids, field, error), hintId].filter(Boolean).join(' ')}
          onChange={(e) => onChange((e.target as HTMLTextAreaElement).value)}
          onBlur={() => {
            remember();
            onBlur();
          }}
        />
        <div className="em-composer__ft">
          <span id={hintId}>{__('A blank line starts a new paragraph.', 'minpin')}</span>
          <span>{sprintf(/* translators: %d: number of words in the text. */ _n('%d word', '%d words', words, 'minpin'), words)}</span>
        </div>
      </div>
      {children}
    </FieldShell>
  );
}
