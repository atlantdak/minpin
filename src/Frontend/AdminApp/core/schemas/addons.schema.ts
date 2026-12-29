// Shape of GET /minpin/v1/addons (AddonsController): the add-ons and the state of each.
import { z } from 'zod';

export const LicenseSchema = z.object({
  state: z.enum(['none', 'active', 'expired']),
  /** YYYY-MM-DD; null: it never ends, or there is none. */
  expires: z.string().nullable(),
  /** From the bundle of all add-ons. */
  bundle: z.boolean(),
  /** The screen of the shop inside WordPress. */
  manage_url: z.string(),
});

export const AddonSchema = z.object({
  id: z.string(),
  name: z.string(),
  description: z.string(),
  /** What it does, in a few words each. */
  points: z.array(z.string()),
  /** planned: there is no such plugin on the site. */
  status: z.enum(['planned', 'inactive', 'active', 'incompatible']),
  version: z.string().nullable(),
  /** The oldest MinPin it works with; null when the add-on does not say. */
  requires: z.string().nullable(),
  settings_url: z.string().nullable(),
  /** The add-on on the Plugins screen of WordPress. */
  plugins_url: z.string().nullable(),
  /** null: licensing is off, the add-on is not switched on, or the viewer is no administrator. */
  license: LicenseSchema.nullable(),
  /** Where it is bought; null: nowhere yet. */
  buy_url: z.string().nullable(),
  /** For a year, in the currency of the list; null: not known. */
  price: z.number().nullable(),
  /** A version newer than the one on the site, or the one to buy. */
  latest: z.string().nullable(),
  /** The MinPin that version needs, when this one is too old for it. */
  latest_requires: z.string().nullable(),
});

export const AddonListSchema = z.object({
  items: z.array(AddonSchema),
  bundle_url: z.string().nullable(),
  bundle_price: z.number().nullable(),
  account_url: z.string().nullable(),
  currency: z.string(),
  /** Prices and new versions come from the website only after a click; null: the viewer is no administrator. */
  shop: z.enum(['not_asked', 'answered', 'silent']).nullable(),
});

/** Names of the add-ons the key was for. */
export const LicenseAnswerSchema = z.object({ activated: z.array(z.string()) });

export type License = z.infer<typeof LicenseSchema>;
export type AddonItem = z.infer<typeof AddonSchema>;
export type AddonList = z.infer<typeof AddonListSchema>;
