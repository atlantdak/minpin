/**
 * Questions of add-ons (settings.form_fields, see docs/addons/extension-points.md). The rules are
 * those of the server, FormField::check(): the customer learns about a mistake before sending.
 */
import { __, sprintf } from './i18n.js';
import { isoDate } from '../../shared/birthDate.ts';
import { isSending, keysOf } from '../../shared/attachedFiles.ts';
import { validateField } from './validators.js';

/** As FormField::FORMATS on the server. */
const FORMATS = { digits: /^\d+$/, postcode: /^(?=.*\d)[A-Z\d][A-Z\d -]{1,8}[A-Z\d]$/i };

const isText = (field) => field.type === 'heading' || field.type === 'paragraph';
const isEmpty = (answer) => answer === undefined || answer === false || answer.length === 0
  || (typeof answer === 'string' && answer.trim() === '');

/** The fields to show for the chosen services. */
export function fieldsFor(fields, serviceIds) {
  return fields.filter((field) => field.services.length === 0 || field.services.some((id) => serviceIds.includes(id)));
}

function errorOf(field, answer) {
  if (isEmpty(answer)) return field.required ? __('This field is required', 'minpin') : null;
  switch (field.type) {
    case 'number':
      return /^-?\d{1,15}([.,]\d{1,6})?$/.test(answer.trim()) ? null : __('Enter a number', 'minpin');
    case 'phone':
      return validateField(answer.trim(), { type: 'phone' });
    case 'email':
      return validateField(answer.trim(), { type: 'email' });
    case 'birthdate':
      return isoDate(answer) ? null : __('Enter a date of birth', 'minpin');
    case 'text':
    case 'textarea':
      if (answer.trim().length > field.max_length) {
        return sprintf(/* translators: %d: number of characters. */ __('Use at most %d characters', 'minpin'), field.max_length);
      }
      if (/<[a-z/!?]/i.test(answer)) return __('HTML tags are not allowed here', 'minpin');
      if (!field.format || FORMATS[field.format].test(answer.trim())) return null;
      return field.format === 'digits' ? __('Use digits only', 'minpin') : __('Enter a postal code', 'minpin');
    case 'file':
      return isSending(answer) ? __('Wait until the file is uploaded', 'minpin') : null;
    default:
      return null;
  }
}

/** @returns {Record<string, string>} what is wrong, by the name of the field */
export function answerErrors(fields, answers) {
  const errors = {};
  for (const field of fields) {
    const error = isText(field) ? null : errorOf(field, answers[field.name]);
    if (error) errors[field.name] = error;
  }
  return errors;
}

function sentAnswer(type, answer) {
  if (type === 'file') return keysOf(answer);
  return type === 'birthdate' ? isoDate(answer) : answer;
}

/** Only what was answered; undefined when nothing was. */
export function answersToSend(fields, answers) {
  const given = fields.filter((field) => !isText(field) && !isEmpty(answers[field.name]));
  return given.length > 0 ? Object.fromEntries(given.map(({ name, type }) => [name, sentAnswer(type, answers[name])])) : undefined;
}
