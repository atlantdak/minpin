// The unsaved changes of the group as the preview and the test email take them.
import { fieldsOf, type SettingsGroupSchema, type SettingsValues } from '@core/schemas/settings.schema';
import { changedKeys } from '../../../lib/draft';
import { validateField } from '../../../lib/validateField';
import { validateEmails } from './validateEmails';

export interface DraftToSend {
  /** Changes the server accepts. */
  values: SettingsValues;
  /** Changed fields with a problem: left out, so one typo does not stop the preview. */
  invalid: string[];
}

export function draftToSend(group: SettingsGroupSchema, base: SettingsValues, draft: SettingsValues): DraftToSend {
  const fields = fieldsOf(group);
  const blank = validateEmails(draft, group);
  const out: DraftToSend = { values: {}, invalid: [] };
  for (const key of changedKeys(base, draft)) {
    const field = fields[key];
    if (!field || field.read_only) continue;
    if (validateField(field, draft[key]) || blank[key]) out.invalid.push(key);
    else out.values[key] = draft[key];
  }
  return out;
}
