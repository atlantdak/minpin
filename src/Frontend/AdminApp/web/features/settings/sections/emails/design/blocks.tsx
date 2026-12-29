// What each block of the email is called, how it looks in the list, and what
// it says about itself there.
import type * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailBlock } from '../../../routeParams';
import {
  IconButtonShape, IconDivider, IconFooter, IconHeading, IconImage, IconTable, IconText, type DesignIconProps,
} from './designIcons';
import { currentLogo } from './logo';
import type { Design } from './useDesign';

export const BLOCK_ICONS: Record<EmailBlock, React.ComponentType<DesignIconProps>> = {
  logo: IconImage,
  header: IconHeading,
  content: IconText,
  details: IconTable,
  button: IconButtonShape,
  divider: IconDivider,
  footer: IconFooter,
};

export function blockTitle(block: EmailBlock): string {
  switch (block) {
    case 'logo': return __('Logo', 'minpin');
    case 'header': return __('Heading', 'minpin');
    case 'content': return __('Email text', 'minpin');
    case 'details': return __('Booking details', 'minpin');
    case 'button': return __('Button', 'minpin');
    case 'divider': return __('Divider', 'minpin');
    case 'footer': return __('Footer', 'minpin');
  }
}

export function blockDescription(block: EmailBlock): string {
  switch (block) {
    case 'logo': return __('Your logo above every email. Without a logo, the site name is shown.', 'minpin');
    case 'header': return __('The large title. Each email has its own words — you set them when you edit the email.', 'minpin');
    case 'content': return __('The words of each email. Set the look here; edit the words in each email.', 'minpin');
    case 'details':
      return __('The card with the service, time, staff and place. It sits inside the email text, where {reservations_details} is.', 'minpin');
    case 'button': return __('A clear button that lets the customer cancel their booking. Only in emails to customers, when online cancelling is on.', 'minpin');
    case 'divider': return __('A thin line to separate the footer.', 'minpin');
    case 'footer': return __('Small print at the bottom of every email.', 'minpin');
  }
}

/** The words of the choice a select setting has now. */
function chosen({ ctx, fields }: Design, key: string): string {
  return fields[key]?.options.find((option) => option.value === ctx.draft[key])?.label ?? '';
}

/** One line about a block: how it is set now. */
export function blockSummary(block: EmailBlock, design: Design): string {
  const { ctx: { draft }, catalog } = design;
  switch (block) {
    case 'logo':
      return currentLogo(draft, catalog)
        ? `${draft.design_logo_width}px · ${chosen(design, 'design_logo_align')} · ${chosen(design, 'design_logo_placement')}`
        : __('Site name as text', 'minpin');
    case 'header': return `${chosen(design, 'design_heading_style')} · ${chosen(design, 'design_heading_align')}`;
    case 'content': return `${chosen(design, 'design_font')} · ${draft.design_text_size}px`;
    case 'details': return chosen(design, 'design_details_layout');
    case 'button': return `“${draft.design_button_label}”`;
    /* translators: %s: thickness in pixels. */
    case 'divider': return sprintf(__('%spx line', 'minpin'), String(draft.design_divider_thickness));
    case 'footer':
      return String(draft.email_footer_text ?? '').replace(/\s+/g, ' ').trim() || __('Empty', 'minpin');
  }
}
