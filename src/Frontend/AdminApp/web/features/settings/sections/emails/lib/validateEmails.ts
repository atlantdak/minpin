import { __ } from '@wordpress/i18n';
import { fieldsOf, type SettingsGroupSchema, type SettingsValues } from '@core/schemas/settings.schema';
import { footerError } from '../design/footerText';
import { TEXT_PARTS } from '../emailStatus';

/** The account email is no use without it; the server refuses such a text too. */
const ACCOUNT_TEXT = 'customer_account_creation_text';
const SETUP_LINK = '{customer_account_setup_link}';

/**
 * Own texts of emails that are blank ('' is the standard text, and the server
 * turns a blank one into it silently — better to say so before saving), and
 * placeholders the footer cannot have.
 */
export function validateEmails(draft: SettingsValues, group: SettingsGroupSchema): Record<string, string> {
  const fields = fieldsOf(group);
  const errors: Record<string, string> = {};
  for (const section of group.sections) {
    if (!fields[`${section.id}_text`]) continue;
    for (const part of TEXT_PARTS) {
      const key = `${section.id}_${part}`;
      const value = draft[key];
      if (typeof value !== 'string' || value === '') continue;
      if (value.trim() === '') {
        errors[key] = __('This can’t be empty.', 'minpin');
      } else if (key === ACCOUNT_TEXT && !value.includes(SETUP_LINK)) {
        errors[key] = __('Keep {customer_account_setup_link} in the text. Without it customers can’t choose a password.', 'minpin');
      }
    }
  }
  // The old standard footer has another placeholder; emails replace it themselves.
  const footer = draft.email_footer_text;
  const wrong = typeof footer === 'string' && footer !== fields.email_footer_text?.default ? footerError(footer) : null;
  if (wrong) errors.email_footer_text = wrong;
  return errors;
}
