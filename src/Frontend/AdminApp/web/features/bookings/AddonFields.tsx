// AddonFields.tsx — questions of add-ons in a new booking. What customers must answer is only
// marked here: staff often book without the customer at hand.
import React, { useId } from 'react';
import { __ } from '@wordpress/i18n';
import type { AddonField } from '@core/types/boot-payload';
import type { AttachedFile } from '../../../../shared/attachedFiles';
import { isAnswered, type AddonAnswers } from './addonAnswers';
import { BirthDateQuestion } from './BirthDateQuestion';
import { FileQuestion, type FilesUpdate } from './FileQuestion';

type Answer = AddonAnswers[string];

interface Props {
  fields: readonly AddonField[];
  answers: AddonAnswers;
  errors: Record<string, string>;
  /** A question with files gives a function: they are sent while the form is being filled in. */
  onAnswer: (name: string, answer: Answer | FilesUpdate) => void;
  /** As the customer sees them: a star at what must be answered instead of the note for staff. */
  asCustomer?: boolean;
}

const INPUTS: Record<string, React.InputHTMLAttributes<HTMLInputElement>> = {
  text: { type: 'text' },
  number: { type: 'text', inputMode: 'decimal' },
  date: { type: 'date' },
  phone: { type: 'tel' },
  email: { type: 'email' },
};

export function AddonFields({ fields, answers, errors, onAnswer, asCustomer = false }: Props) {
  return (
    <div className="nb-questions" role="group" aria-label={__('Questions from the booking form', 'minpin')}>
      {fields.map((field) => (
        <Question
          key={field.name}
          field={field}
          answer={answers[field.name]}
          error={errors[field.name]}
          asCustomer={asCustomer}
          onAnswer={(answer) => onAnswer(field.name, answer)}
        />
      ))}
    </div>
  );
}

interface QuestionProps {
  field: AddonField;
  answer?: Answer;
  error?: string;
  onAnswer: (answer: Answer | FilesUpdate) => void;
  asCustomer: boolean;
}

function Question({ field, answer, error, onAnswer, asCustomer }: QuestionProps) {
  const id = useId();
  if (field.type === 'heading') return <h3 className="nb-questions__title">{field.label}</h3>;
  if (field.type === 'paragraph') return <p className="nb-note nb-note--left">{field.label}</p>;

  const label = field.required && asCustomer ? `${field.label} *` : field.label;
  const skipped = field.required && !asCustomer && !isAnswered(answer);
  const hasHelp = field.help !== '' || skipped;
  const notes = (
    <>
      {hasHelp && (
        <div id={`${id}-help`}>
          {field.help !== '' && <p className="field__help">{field.help}</p>}
          {skipped && <p className="field__help">{__('Customers must answer this. You may leave it empty.', 'minpin')}</p>}
        </div>
      )}
      {error && <p id={`${id}-error`} className="field__error" role="alert">{error}</p>}
    </>
  );
  const about = {
    'aria-describedby': [hasHelp && `${id}-help`, error && `${id}-error`].filter(Boolean).join(' ') || undefined,
    'aria-invalid': error ? true : undefined,
  };

  if (field.type === 'file' && field.file) {
    return (
      <FileQuestion
        field={{ ...field, file: field.file }}
        id={id}
        label={label}
        notes={notes}
        describedBy={about['aria-describedby']}
        wrong={Boolean(error)}
        files={(answer as AttachedFile[] | undefined) ?? []}
        // The preview in the settings sends nothing.
        disabled={asCustomer}
        onChange={onAnswer}
      />
    );
  }

  if (field.type === 'birthdate') {
    return <BirthDateQuestion id={id} label={label} notes={notes} answer={answer} describedBy={about['aria-describedby']} wrong={Boolean(error)} onChange={onAnswer} />;
  }

  if (field.type === 'checkbox') {
    return (
      <div className="field">
        <label className="nb-questions__option">
          <input type="checkbox" checked={answer === true} {...about} onChange={(e) => onAnswer((e.target as HTMLInputElement).checked)} />
          <span>{label}</span>
        </label>
        {notes}
      </div>
    );
  }

  if (field.type === 'radio' || field.type === 'checkboxes') {
    const several = field.type === 'checkboxes';
    const chosen = Array.isArray(answer) ? answer as string[] : [answer];
    const toggle = (value: string, checked: boolean) => {
      if (!several) onAnswer(value);
      else onAnswer([...chosen.filter((v): v is string => typeof v === 'string' && v !== value), ...(checked ? [value] : [])]);
    };
    return (
      <fieldset className="field nb-questions__group" aria-describedby={about['aria-describedby']}>
        <legend className="field__label">{label}</legend>
        {field.options.map((option) => (
          <label key={option.value} className="nb-questions__option">
            <input
              type={several ? 'checkbox' : 'radio'}
              name={id}
              value={option.value}
              checked={chosen.includes(option.value)}
              onChange={(e) => toggle(option.value, (e.target as HTMLInputElement).checked)}
            />
            <span>{option.label}</span>
          </label>
        ))}
        {notes}
      </fieldset>
    );
  }

  const value = typeof answer === 'string' ? answer : '';
  return (
    <div className="field">
      <label className="field__label" htmlFor={id}>{label}</label>
      {(field.type === 'select' || field.type === 'country') && (
        <select id={id} className="bk-select" value={value} {...about} onChange={(e) => onAnswer((e.target as HTMLSelectElement).value)}>
          <option value="">{__('Choose…', 'minpin')}</option>
          {field.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      )}
      {field.type === 'textarea' && (
        <textarea id={id} className="bk-textarea" rows={3} placeholder={field.placeholder || undefined} maxLength={field.max_length} value={value} {...about} onInput={(e) => onAnswer((e.target as HTMLTextAreaElement).value)} />
      )}
      {INPUTS[field.type] && (
        <input
          id={id}
          className={`bk-input${error ? ' bk-input--error' : ''}`}
          // Someone else's details: the browser must not offer the admin's own.
          autoComplete="off"
          maxLength={field.type === 'text' ? field.max_length : undefined}
          value={value}
          placeholder={field.placeholder || undefined}
          {...INPUTS[field.type]}
          {...(field.format === 'digits' ? { inputMode: 'numeric' as const } : {})}
          {...about}
          onInput={(e) => onAnswer((e.target as HTMLInputElement).value)}
        />
      )}
      {notes}
    </div>
  );
}
