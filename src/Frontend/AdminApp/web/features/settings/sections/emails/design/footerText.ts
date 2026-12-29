// The footer of the email design (EmailRenderer::footer()).
import { __ } from '@wordpress/i18n';

export const FOOTER_TAGS = ['site_title', 'site_link'];

export function footerError(text: string): string | null {
  const tags = Array.from(text.matchAll(/\{([\w-]+)\}/g), (match) => match[1].toLowerCase());
  return tags.some((tag) => !FOOTER_TAGS.includes(tag)) ? __('Only {site_title} and {site_link} work in the footer.', 'minpin') : null;
}
