// The window that edits one entry of a list. It changes the draft of the section only when it is
// confirmed; the section is saved with "Save changes" as any other setting.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { SettingItem, SettingItemForm } from '@core/schemas/settings.schema';
import { Button } from '@web/components/ui/Button';
import { Dialog } from '@web/components/overlay/Dialog';
import { AddonFields } from '@web/features/bookings/AddonFields';
import type { AddonAnswers } from '@web/features/bookings/addonAnswers';
import { asQuestion, isSaved, itemErrors, itemTitle, shownFields } from './itemForm';
import { SettingsField } from './SettingsField';

export interface ItemDialogProps {
  form: SettingItemForm;
  item: SettingItem;
  isNew: boolean;
  idPrefix: string;
  onDone: (item: SettingItem) => void;
  onCancel: () => void;
}

export function ItemDialog({ form, item: start, isNew, idPrefix, onDone, onCancel }: ItemDialogProps) {
  const [item, setItem] = React.useState(start);
  const [touched, setTouched] = React.useState<Record<string, true>>({});
  const [tried, setTried] = React.useState(false);
  const body = React.useRef<HTMLFormElement>(null);
  const errors = itemErrors(form, item);

  // The first field and not the × of the window.
  React.useEffect(() => body.current?.querySelector<HTMLElement>('select, input, textarea')?.focus(), []);

  const done = () => {
    if (Object.keys(errors).length === 0) {
      onDone(item);
      return;
    }
    setTried(true);
    setTimeout(() => body.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(), 0);
  };

  return (
    <Dialog
      open
      size={form.preview ? 'lg' : 'md'}
      title={isNew ? form.texts.add : itemTitle(form, start)}
      onClose={onCancel}
      // A click past the window must not lose what was typed.
      closeOnScrim={false}
      footer={
        <>
          <Button variant="outline" onClick={onCancel}>{__('Cancel', 'minpin')}</Button>
          <Button variant="primary" onClick={done}>{isNew ? __('Add', 'minpin') : __('Done', 'minpin')}</Button>
        </>
      }
    >
      <form
        ref={body}
        className={form.preview ? 'it-edit it-edit--preview' : 'it-edit'}
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          done();
        }}
      >
        <div className="it-edit__fields">
          {/* The switch is in the list. */}
          {shownFields(form, item).filter((field) => field.key !== form.switch_key).map((field) => (
            <SettingsField
              key={field.key}
              field={field}
              value={item[field.key]}
              onChange={(value) => setItem((prev) => ({ ...prev, [field.key]: value as SettingItem[string] }))}
              onBlur={() => setTouched((prev) => ({ ...prev, [field.key]: true }))}
              error={tried || touched[field.key] ? errors[field.key] ?? null : null}
              changed={false}
              idPrefix={idPrefix}
            />
          ))}
          {form.texts.id_help && isSaved(item) ? (
            <p className="field__help set-help">{sprintf(form.texts.id_help, String(item.id))}</p>
          ) : null}
        </div>
        {form.preview === 'question' ? <QuestionPreview form={form} item={item} /> : null}
      </form>
    </Dialog>
  );
}

function QuestionPreview({ form, item }: { form: SettingItemForm; item: SettingItem }) {
  const [answers, setAnswers] = React.useState<AddonAnswers>({});
  const question = asQuestion(form, item);
  // An answer to one type of question is nothing to another.
  React.useEffect(() => setAnswers({}), [item.type]);

  return (
    <section className="it-preview" aria-label={__('Preview', 'minpin')}>
      <h3 className="it-preview__t">{__('What the customer sees', 'minpin')}</h3>
      {question ? (
        <AddonFields
          fields={[question]}
          answers={answers}
          errors={{}}
          onAnswer={(name, answer) => { if (typeof answer !== 'function') setAnswers({ [name]: answer }); }}
          asCustomer
        />
      ) : (
        <p className="field__help">{__('Start typing, and it will appear here.', 'minpin')}</p>
      )}
    </section>
  );
}
