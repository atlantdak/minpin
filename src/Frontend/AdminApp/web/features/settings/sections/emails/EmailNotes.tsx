// What may be wrong with the placeholders of an email, with one-click fixes.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalogItem } from '@core/schemas/emails.schema';
import { IconAlertTriangle, IconInfo } from '@web/components/ui/Icons';
import type { TextPart } from './emailStatus';
import { CANCEL_TAG, DETAILS_TAG, type PlaceholderNote } from './lib/placeholders';

export interface EmailNotesProps {
  email: EmailCatalogItem;
  notes: PlaceholderNote[];
  onFix: (part: TextPart, from: string, to: string) => void;
  onRemoveCancelLink: () => void;
  onAddDetails: () => void;
}

const token = (tag: string) => `{${tag}}`;

/** The sentence with {placeholders} in the code font. */
function WithTokens({ text }: { text: string }) {
  return (
    <span>
      {text.split(/(\{[\w-]+\})/).map((chunk, i) => (i % 2 ? <code key={i} className="em-tok">{chunk}</code> : chunk))}
    </span>
  );
}

function problemText(note: Extract<PlaceholderNote, { tag: string }>, email: EmailCatalogItem): string {
  const tag = token(note.tag);
  const where = { subject: __('subject', 'minpin'), heading: __('heading', 'minpin'), text: __('text', 'minpin') }[note.part];
  const what =
    note.kind === 'misplaced'
      ? /* translators: 1: a placeholder, 2: "subject", "heading" or "text". */
        __('%1$s in the %2$s doesn’t work in this part of this email', 'minpin')
      : /* translators: 1: a placeholder, 2: "subject", "heading" or "text". */
        __('%1$s in the %2$s isn’t a placeholder we know', 'minpin');
  const result =
    email.audience === 'customer'
      ? __('the customer would see it as written.', 'minpin')
      : email.audience === 'employee'
        ? __('the employee would see it as written.', 'minpin')
        : email.audience === 'address'
          ? __('they would see it as written.', 'minpin')
          : __('you would see it as written.', 'minpin');
  /* translators: %s: a placeholder. */
  const guess = note.suggest ? ` ${sprintf(__('Did you mean %s?', 'minpin'), token(note.suggest))}` : '';
  return `${sprintf(what, tag, where)} — ${result}${guess}`;
}

export function EmailNotes({ email, notes, onFix, onRemoveCancelLink, onAddDetails }: EmailNotesProps) {
  return (
    <div className="em-notes" aria-live="polite">
      {notes.map((note) => {
        if (note.kind === 'no_details') {
          return (
            <Note key={note.kind} tone="muted" action={__('Add', 'minpin')} actionLabel={__('Add booking details', 'minpin')} onAction={onAddDetails}>
              {sprintf(
                /* translators: %s: a placeholder. */
                __('No booking details in this email. Add %s to show the service, time and place.', 'minpin'),
                token(DETAILS_TAG),
              )}
            </Note>
          );
        }
        if (note.kind === 'two_cancels') {
          return (
            <Note key={note.kind} tone="warn" action={__('Remove from text', 'minpin')} onAction={onRemoveCancelLink}>
              {sprintf(
                /* translators: %s: a placeholder. */
                __('The text has %s and the email also has a cancel button — customers would see two ways to cancel.', 'minpin'),
                token(CANCEL_TAG),
              )}
            </Note>
          );
        }
        const { part, tag, suggest } = note;
        return (
          <Note
            key={`${part}-${tag}`}
            tone="warn"
            action={suggest ? __('Fix', 'minpin') : undefined}
            /* translators: %s: a placeholder with a typo. */
            actionLabel={sprintf(__('Fix %s', 'minpin'), token(tag))}
            onAction={() => suggest && onFix(part, tag, suggest)}
          >
            {problemText(note, email)}
          </Note>
        );
      })}
    </div>
  );
}

interface NoteProps {
  tone: 'warn' | 'muted';
  /** Its words; no action without them. */
  action?: string;
  actionLabel?: string;
  onAction: () => void;
  children: string;
}

function Note({ tone, action, actionLabel, onAction, children }: NoteProps) {
  const Icon = tone === 'warn' ? IconAlertTriangle : IconInfo;
  return (
    <div className={`set-note set-note--${tone} em-fix`}>
      <Icon size={16} />
      <WithTokens text={children} />
      {action ? (
        <button type="button" className="set-linkb" aria-label={actionLabel} onClick={onAction}>
          {action}
        </button>
      ) : null}
    </div>
  );
}
