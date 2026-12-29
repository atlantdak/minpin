// addonAnswers.ts — questions add-ons put into the booking form (docs/addons/extension-points.md),
// for a new booking. The server checks the answers; a refusal names the wrong ones.
import { __ } from '@wordpress/i18n';
import type { AddonField } from '@core/types/boot-payload';
import { isoDate } from '../../../../shared/birthDate';
import { isSending, keysOf, type AttachedFile } from '../../../../shared/attachedFiles';

export type AddonAnswers = Record<string, string | string[] | boolean | AttachedFile[]>;
export type SentAnswers = Record<string, string | string[] | boolean>;

export function fieldsFor(fields: readonly AddonField[], serviceIds: readonly number[]): AddonField[] {
  return fields.filter((field) => field.services.length === 0 || field.services.some((id) => serviceIds.includes(id)));
}

const isText = (field: AddonField) => field.type === 'heading' || field.type === 'paragraph';

export function isAnswered(answer: AddonAnswers[string] | undefined): boolean {
  if (typeof answer === 'string') return answer.trim() !== '';
  return answer !== undefined && answer !== false && (answer === true || answer.length > 0);
}

function sentAnswer(type: string, answer: AddonAnswers[string]): SentAnswers[string] {
  if (type === 'file') return keysOf(answer as AttachedFile[]);
  // An unfinished date goes as it is: the server says what is wrong with it.
  return type === 'birthdate' ? isoDate(answer) ?? answer as string : answer as SentAnswers[string];
}

/** Only what was answered; undefined when nothing was. */
export function answersToSend(fields: readonly AddonField[], answers: AddonAnswers): SentAnswers | undefined {
  const given = fields.filter((field) => !isText(field) && isAnswered(answers[field.name]));
  return given.length > 0 ? Object.fromEntries(given.map(({ name, type }) => [
    name,
    sentAnswer(type, answers[name]),
  ])) : undefined;
}

/** What keeps the booking from being sent. */
export function unfinished(fields: readonly AddonField[], answers: AddonAnswers): Record<string, string> {
  return Object.fromEntries(fields.filter(({ name }) => isSending(answers[name])).map(({ name }) => [name, __('Wait until the file is uploaded', 'minpin')]));
}

/** The refusal of the answers: what is wrong by field, and the fields the server has now. */
export function answersRefused(error: unknown): { errors: Record<string, string>; fields: AddonField[] } | null {
  const { code, data } = (error ?? {}) as { code?: string; data?: { errors: Record<string, string>; fields: AddonField[] } };
  return code === 'minpin_form_fields_invalid' && data ? { errors: data.errors, fields: data.fields } : null;
}
