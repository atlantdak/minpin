// "Message": the subject, heading and text of one email, and its switch.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { EmailCatalog, EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingField } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { Button } from '@web/components/ui/Button';
import { IconInfo, IconRotateCcw } from '@web/components/ui/Icons';
import { ChangedDot } from '../../fields/FieldShell';
import { fieldProps, type FieldContext } from '../../GenericSection';
import { EmailLineField } from './EmailLineField';
import { EmailNotes } from './EmailNotes';
import { TextComposer } from './TextComposer';
import type { TextPart } from './emailStatus';
import { insertParagraph } from './lib/insertAtCursor';
import { shownText, storedText } from './lib/ownText';
import { CANCEL_TAG, DETAILS_TAG, placeholderNotes, removeTag, replaceTag, type EmailTexts } from './lib/placeholders';

export interface EmailMessageCardProps {
  email: EmailCatalogItem;
  catalog: EmailCatalog;
  fields: Record<string, SettingField>;
  ctx: FieldContext;
  /** The owner's own words, not the standard ones. */
  own: boolean;
  /** The email has the "Cancel booking" button. */
  buttonShown: boolean;
  onRestore: () => void;
}

export function EmailMessageCard({ email, catalog, fields, ctx, own, buttonShown, onRestore }: EmailMessageCardProps) {
  const keyOf = (part: TextPart) => `${email.key}_${part}`;
  const shown = (part: TextPart) => shownText(String(ctx.draft[keyOf(part)] ?? ''), fields[keyOf(part)]?.fallback ?? '');
  const texts: EmailTexts = { subject: shown('subject'), heading: shown('heading'), text: shown('text') };
  const write = (part: TextPart, text: string) =>
    ctx.setValue(keyOf(part), storedText(text, fields[keyOf(part)]?.fallback ?? ''));
  /** A fix takes its note away with the button: the focus goes to the field. */
  const fix = (part: TextPart, text: string) => {
    write(part, text);
    document.getElementById(`${ctx.idPrefix}-${keyOf(part)}`)?.focus();
  };

  const props = (part: TextPart) => {
    const { field, onBlur, error, changed, idPrefix } = fieldProps(fields[keyOf(part)], ctx);
    return {
      field,
      onBlur: () => onBlur?.(),
      error: error ?? null,
      changed,
      idPrefix,
      email,
      catalog,
      text: texts[part],
      onChange: (text: string) => write(part, text),
    };
  };
  const isEmail = email.channel === 'email';
  const toggle = fieldProps(fields[email.key], ctx);

  return (
    <FormSection
      title={
        <>
          {__('Message', 'minpin')}
          {own ? <span className="em-row__tag em-own">· {__('Your text', 'minpin')}</span> : null}
        </>
      }
      description={
        email.audience === 'admin' && isEmail
          ? __('What you get in your inbox. Placeholders in braces are filled in for each booking.', 'minpin')
          : email.audience === 'address' || email.audience === 'admin'
            ? __('Placeholders in braces are filled in for each booking.', 'minpin')
            : email.audience === 'employee'
            ? __('What the employee reads. Placeholders in braces are filled in for each booking.', 'minpin')
            : __('What the customer reads. Placeholders in braces are filled in for each booking.', 'minpin')
      }
      className="em-message"
      headerExtra={
        <label className="field__toggle-wrap em-hd-tgl">
          <input
            type="checkbox"
            checked={toggle.value === true}
            disabled={toggle.field.read_only}
            onChange={(e) => toggle.onChange((e.target as HTMLInputElement).checked)}
          />
          <span className="field__toggle" aria-hidden="true" />
          <span>
            {isEmail ? __('Send this email', 'minpin') : __('Send this message', 'minpin')}
            {toggle.changed ? <ChangedDot /> : null}
          </span>
        </label>
      }
    >
      {catalog.multilingual ? (
        <p className="set-note set-note--info em-full">
          <IconInfo size={16} />
          <span>{__('Your site has more than one language. These words go to every customer as written.', 'minpin')}</span>
        </p>
      ) : null}
      {isEmail ? <EmailLineField {...props('subject')} part="subject" insertLabel={__('Insert a placeholder into the subject', 'minpin')} /> : null}
      {isEmail ? <EmailLineField {...props('heading')} part="heading" insertLabel={__('Insert a placeholder into the heading', 'minpin')} /> : null}
      <TextComposer {...props('text')}>
        <EmailNotes
          email={email}
          notes={placeholderNotes(email, texts, catalog, buttonShown)}
          onFix={(part, from, to) => fix(part, replaceTag(texts[part], from, to))}
          onRemoveCancelLink={() => fix('text', removeTag(texts.text, CANCEL_TAG))}
          onAddDetails={() =>
            fix('text', insertParagraph(texts.text.trimEnd(), texts.text.length, texts.text.length, `{${DETAILS_TAG}}`).value)
          }
        />
      </TextComposer>
      <div className="em-restore em-full">
        <Button variant="outline" size="sm" disabled={!own} onClick={onRestore}>
          <IconRotateCcw size={16} />
          {__('Restore standard text', 'minpin')}
        </Button>
        <span>{own ? __('You changed the standard text.', 'minpin') : __('This is the standard text.', 'minpin')}</span>
      </div>
    </FormSection>
  );
}
