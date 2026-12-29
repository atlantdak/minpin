// src/Frontend/AdminApp/core/schemas/emails.schema.ts
//
// Shapes of the /minpin/v1/emails tools (EmailToolsController):
// - GET  /emails/catalog → what the "Customer emails" screens need besides the settings
// - POST /emails/preview → one email with unsaved settings and the sample booking
// - POST /emails/test    → the same email sent to one address
import { z } from 'zod';
import { SettingValueSchema } from './settings.schema';

export const ConfirmationModeSchema = z.enum(['auto', 'manual', 'payment']);

export const AudienceSchema = z.enum(['customer', 'employee', 'admin', 'address']);

/** A notification the owner has made. */
export const OwnNotificationSchema = z.object({
  id: z.number(),
  name: z.string(),
  /** One of `events` of the catalog. */
  event: z.string(),
  audience: AudienceSchema,
  channel: z.string(),
  /** Only about visits of these services and employees; empty: of any. */
  services: z.array(z.number()),
  employees: z.array(z.number()),
});

export const EmailCatalogItemSchema = z.object({
  /** Key of the on/off setting; the texts are `<key>_subject`, `_heading`, `_text`. */
  key: z.string(),
  audience: AudienceSchema,
  label: z.string(),
  /** Confirmation modes the email goes out in. */
  modes: z.array(ConfirmationModeSchema),
  /** When it goes out: by mode, or `all`. */
  when: z.record(z.string()),
  /** `online_cancel`: sent only while customers can cancel online; `account_creation`: while bookings create accounts. */
  requires: z.string().nullable(),
  /** Whether it can carry the "Cancel booking" button. */
  button: z.boolean(),
  /** Sent some hours before or after a visit; null: when something happens to the booking. */
  timed: z.enum(['before', 'after']).nullable(),
  /** 'email' or a channel of an add-on. */
  channel: z.string(),
  /** Null: one of MinPin's own. */
  custom: OwnNotificationSchema.nullable(),
  placeholders: z.array(z.string()),
});

export const EmailPlaceholderSchema = z.object({
  tag: z.string(),
  label: z.string(),
  group: z.string(),
  /** Its value is ready HTML: works in the text only, not in a subject or heading. */
  block: z.boolean(),
  /** What an add-on says about its placeholder. */
  description: z.string().optional(),
  sample: z.string(),
});

export const EmailCatalogSchema = z.object({
  confirmation_mode: ConfirmationModeSchema,
  online_cancel: z.boolean(),
  /** `account_creation_disabled`: bookings create no accounts, and no email about them goes out. */
  account_creation: z.string(),
  multilingual: z.boolean(),
  site: z.object({ title: z.string(), link: z.string() }),
  logo: z.object({ id: z.number(), url: z.string(), source: z.enum(['media', 'url', 'none']) }),
  // What emails show while no logo is saved; '' when the brand has none.
  brand_logo: z.string().optional(),
  footer: z.object({ default: z.string() }),
  emails: z.array(EmailCatalogItemSchema),
  /** What the owner's own notifications can be about, and what they can be sent with. */
  events: z.array(z.object({ id: z.string(), label: z.string() })),
  channels: z.array(z.object({ id: z.string(), label: z.string(), audiences: z.array(AudienceSchema) })),
  placeholders: z.array(EmailPlaceholderSchema),
  presets: z.record(z.object({ label: z.string(), description: z.string(), values: z.record(SettingValueSchema) })),
  fonts: z.array(z.object({ value: z.string(), label: z.string() })),
});

export const EmailPreviewSchema = z.object({ subject: z.string(), snippet: z.string(), html: z.string() });
export const EmailTestResultSchema = z.object({ sent: z.boolean(), to: z.string() });

export type ConfirmationMode = z.infer<typeof ConfirmationModeSchema>;
export type OwnNotification = z.infer<typeof OwnNotificationSchema>;
export type EmailCatalogItem = z.infer<typeof EmailCatalogItemSchema>;
export type EmailPlaceholder = z.infer<typeof EmailPlaceholderSchema>;
export type EmailCatalog = z.infer<typeof EmailCatalogSchema>;
export type EmailPreview = z.infer<typeof EmailPreviewSchema>;
export type EmailTestResult = z.infer<typeof EmailTestResultSchema>;
