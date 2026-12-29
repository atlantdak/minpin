// Address parameters of the settings screen (?tab=emails&email=…). Rubbish is
// dropped, not rejected: parseRoute turns a rejected parameter into an error screen.
import { z } from 'zod';

/** Blocks of the email design (EmailDesign::BLOCKS and the booking details). */
export const EMAIL_BLOCKS = ['logo', 'header', 'content', 'details', 'button', 'divider', 'footer'] as const;
export type EmailBlock = (typeof EMAIL_BLOCKS)[number];

const emailKey = () => z.string().regex(/^[a-z_]{3,40}$/).optional().catch(undefined);

export const SETTINGS_LIST_PARAMS = z.object({
  /** Customer emails: the email that is open. */
  email: emailKey(),
  /** Customer emails: the design is open, on a block, with an email in the preview. */
  design: z.literal('1').optional().catch(undefined),
  block: z.enum(EMAIL_BLOCKS).optional().catch(undefined),
  /** Customer emails: the design is open on its Style tab. */
  panel: z.literal('style').optional().catch(undefined),
  preview: emailKey(),
});
