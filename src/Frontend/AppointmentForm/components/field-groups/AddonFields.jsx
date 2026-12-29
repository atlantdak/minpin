import { __ } from '../../core/i18n.js';
import { useFieldId } from '../../hooks/useFieldId.js';
import { BirthDateField } from './BirthDateField.jsx';
import { FileField } from './FileField.jsx';
import ui from '../../styles/ui.module.css';
import styles from '../../styles/addon-fields.module.css';

const INPUTS = {
  text: { type: 'text' },
  number: { type: 'text', inputMode: 'decimal' },
  date: { type: 'date' },
  phone: { type: 'tel', autoComplete: 'tel' },
  email: { type: 'email', autoComplete: 'email' },
};

/**
 * Questions of add-ons, among the details of the customer.
 *
 * @param {{ fields: object[], client: object, answers: Record<string, unknown>, errors: Record<string, string>, onAnswer: (name: string, answer: unknown) => void }} props
 */
export function AddonFields({ fields, client, answers, errors, onAnswer }) {
  return fields.map((field) => (
    <AddonField
      key={field.name} field={field} client={client} answer={answers[field.name]} error={errors[field.name]}
      onAnswer={(answer) => onAnswer(field.name, answer)}
    />
  ));
}

function AddonField({ field, client, answer, error, onAnswer }) {
  const id = useFieldId();
  if (field.type === 'heading') return <h4 class={styles.heading}>{field.label}</h4>;
  if (field.type === 'paragraph') return <p class={styles.paragraph}>{field.label}</p>;

  const name = <>{field.label}{field.required && <span class={styles.star} aria-hidden="true"> *</span>}</>;
  const notes = (
    <>
      {field.help && <p id={`${id}-help`} class={styles.help}>{field.help}</p>}
      {error && <p id={`${id}-error`} class={ui.errorText}>{error}</p>}
    </>
  );
  const about = {
    'aria-describedby': [field.help && `${id}-help`, error && `${id}-error`].filter(Boolean).join(' ') || undefined,
  };
  const state = { ...about, 'aria-required': field.required ? 'true' : undefined, 'aria-invalid': error ? 'true' : undefined };
  // Where the form puts the keyboard after a refusal.
  const target = error ? '' : undefined;

  if (field.type === 'file') {
    return <FileField field={field} id={id} name={name} notes={notes} files={answer} state={state} target={target} client={client} onChange={onAnswer} />;
  }

  if (field.type === 'birthdate') {
    return <BirthDateField id={id} name={name} notes={notes} answer={answer} about={about} wrong={Boolean(error)} target={target} onChange={onAnswer} />;
  }

  if (field.type === 'checkbox') {
    return (
      <div class={ui.fieldGroup}>
        <label class={styles.option}>
          <input type="checkbox" checked={answer === true} data-wrong={target} {...state} onChange={(e) => onAnswer(e.target.checked)} />
          <span>{name}</span>
        </label>
        {notes}
      </div>
    );
  }

  if (field.type === 'radio' || field.type === 'checkboxes') {
    const several = field.type === 'checkboxes';
    const chosen = several ? answer || [] : [answer];
    const toggle = (value, checked) => {
      if (!several) return onAnswer(value);
      return onAnswer(checked ? [...chosen, value] : chosen.filter((v) => v !== value));
    };
    return (
      // A group has no "required" or "invalid" of its own: the star and the error say it.
      <fieldset class={styles.group} role={several ? undefined : 'radiogroup'} {...(several ? about : state)}>
        <legend class={ui.label}>{name}{several && field.required && <span class={styles.srOnly}> {__('(required)', 'minpin')}</span>}</legend>
        {field.options.map((option, i) => (
          <label key={option.value} class={styles.option}>
            <input
              type={several ? 'checkbox' : 'radio'} name={id} value={option.value} checked={chosen.includes(option.value)}
              data-wrong={i === 0 ? target : undefined} onChange={(e) => toggle(option.value, e.target.checked)}
            />
            <span>{option.label}</span>
          </label>
        ))}
        {notes}
      </fieldset>
    );
  }

  const control = {
    id,
    class: `${ui.input} ${error ? ui.inputError : ''}`,
    value: answer || '',
    'data-wrong': target,
    ...state,
    ...(field.placeholder ? { placeholder: field.placeholder } : {}),
  };
  return (
    <div class={ui.fieldGroup}>
      <label class={ui.label} for={id}>{name}</label>
      {(field.type === 'select' || field.type === 'country') && (
        <select {...control} autoComplete={field.type === 'country' ? 'country' : undefined} onChange={(e) => onAnswer(e.target.value)}>
          <option value="">{__('Choose…', 'minpin')}</option>
          {field.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      )}
      {field.type === 'textarea' && <textarea {...control} rows={4} maxLength={field.max_length} onInput={(e) => onAnswer(e.target.value)} />}
      {INPUTS[field.type] && (
        <input {...control} {...INPUTS[field.type]} {...(field.format === 'digits' ? { inputMode: 'numeric' } : {})} name={field.type === 'date' ? field.name : undefined} maxLength={field.type === 'text' ? field.max_length : undefined} onInput={(e) => onAnswer(e.target.value)} />
      )}
      {notes}
    </div>
  );
}
