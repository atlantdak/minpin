// stillNeeded.ts — what a new booking is missing, in one sentence.
import { __, sprintf } from '@wordpress/i18n';
import type { ValidationIssue } from './hooks/useCreateBookingValidation';

/** "Still needed: a time and a customer."; null when nothing is. */
export function stillNeeded(issues: readonly ValidationIssue[]): string | null {
  const needs = [...new Set(issues.filter((i) => i.severity === 'error').map((i) => i.need))];
  if (needs.length === 0) return null;
  const list = needs.length === 1
    ? needs[0]
    : sprintf(/* translators: 1: things separated by commas, 2: the last thing. */ __('%1$s and %2$s', 'minpin'), needs.slice(0, -1).join(', '), needs[needs.length - 1]);
  return sprintf(/* translators: %s: what is missing, like "a time and a customer". */ __('Still needed: %s.', 'minpin'), list);
}
