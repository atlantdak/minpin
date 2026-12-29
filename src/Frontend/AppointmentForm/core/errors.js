/**
 * Text to show for a failed request. An answer from the server (ApiError, has a status)
 * carries its own message, and so does an error written for the visitor (forVisitor); anything else means no usable answer arrived, and the
 * browser's wording ("Failed to fetch") says nothing to a customer.
 */
import { __ } from './i18n.js';

export function errorMessage(err) {
  return err?.status || err?.forVisitor
    ? err.message
    : __('Could not reach the server. Please check your connection and try again.', 'minpin');
}
