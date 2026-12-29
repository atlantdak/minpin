// src/Frontend/AdminApp/core/types/boot-payload.ts
import { z } from 'zod';

const MenuMetaSchema = z.object({
  label: z.string(),
  icon: z.string(),
  position: z.number(),
  group: z.string().optional(),
  // True means the module has a route but no visible menu entry (e.g. the
  // notifications bell's "See all" destination) — sidebar and WP admin menu
  // skip it; the command palette does not. Absent/false is the default.
  hidden: z.boolean().optional(),
});

const RouteMetaSchema = z.object({
  defaultView: z.string(),
  supportedViews: z.array(z.string()),
  supportedTabs: z.array(z.string()),
  // Display name per tab id ("emails" → "Customer emails"). PHP sends it only
  // when non-empty, but an empty PHP array would arrive as `[]` — read it as {}.
  tabLabels: z
    .preprocess((v) => (Array.isArray(v) && v.length === 0 ? {} : v), z.record(z.string()))
    .optional(),
  entityParam: z.string().nullable(),
  aliases: z.array(z.string()),
});

const RouteEntrySchema = z.object({
  module: z.string(),
  capability: z.string(),
  menu: MenuMetaSchema,
  route: RouteMetaSchema,
});

const SerializedAppRouteSchema = z.object({
  module: z.string(),
  view: z.string(),
  tab: z.string().nullable(),
  entityId: z.number().nullable(),
  params: z.record(z.string()),
});

export const RouteResolutionSchema = z.discriminatedUnion('kind', [
  z.object({ kind: z.literal('resolved'), route: SerializedAppRouteSchema }),
  z.object({
    kind: z.literal('forbidden'),
    attemptedModule: z.string(),
    requiredCapability: z.string(),
  }),
  z.object({ kind: z.literal('unknown-module'), attemptedSlug: z.string() }),
  z.object({
    kind: z.literal('unknown-view'),
    module: z.string(),
    attemptedView: z.string(),
    supportedViews: z.array(z.string()),
  }),
]);

/** A question an add-on puts into the booking form (FormField::toArray()). */
const AddonFieldSchema = z.object({
  name: z.string(),
  type: z.string(),
  label: z.string(),
  help: z.string(),
  placeholder: z.string().optional(),
  format: z.string().optional(),
  required: z.boolean(),
  max_length: z.number(),
  options: z.array(z.object({ value: z.string(), label: z.string() })),
  services: z.array(z.number()),
  file: z.object({
    types: z.array(z.string()),
    accept: z.string(),
    max_size: z.number(),
    max_files: z.number(),
    upload: z.string(),
  }).optional(),
});
export type AddonField = z.infer<typeof AddonFieldSchema>;

export const BootPayloadSchema = z.object({
  env: z.object({
    pluginVersion: z.string(),
    layoutMode: z.enum(['embedded-wp-admin', 'minimal-admin', 'standalone']),
    restRoot: z.string(),
    nonce: z.string(),
    assetsUrl: z.string(),
    adminUrl: z.string(),
    appBaseUrl: z.string(),
    // '' for a viewer who is kept out of wp-admin, like adminUrl.
    dashboardUrl: z.string(),
    profileUrl: z.string(),
    logoutUrl: z.string(),
    nonceUrl: z.string().optional(),
    // The app on the whole window, from wp-admin; '' or absent when there is no such address.
    standaloneUrl: z.string().optional(),
    locale: z.string(),
    // BCP-47 locale (e.g. 'en-US') for Intl formatting; 'locale' is the WP underscore form.
    localeBcp47: z.string().optional(),
    timezone: z.string(),
  }),
  // Brand::current() in PHP. `sign` is a picture of the first letters, for a brand without an icon.
  brand: z.object({
    name: z.string(),
    logo: z.string(),
    icon: z.string(),
    sign: z.string(),
    hasMascot: z.boolean(),
  }),
  viewer: z.object({
    currentUser: z.object({
      id: z.number(),
      name: z.string(),
      email: z.string(),
    }),
    capabilities: z.record(z.boolean()),
    // The server applies a restricted booking scope to the viewer (CapabilityProvider::isScoped).
    scoped: z.boolean(),
  }),
  userPreferences: z.object({
    density: z.enum(['comfortable', 'compact']).optional(),
    theme: z.enum(['auto', 'light', 'dark']).optional(),
    preferredCalendarView: z.enum(['day', 'week', 'month']).optional(),
    dashboardLayout: z.any().nullable().optional(),
    hiddenTips: z.array(z.string()).optional(),
    lastVisitedModule: z.string().nullable().optional(),
    listPrefs: z.record(z.any()).optional(),
  }).passthrough(),
  featureFlags: z.record(z.boolean()),
  // All fields optional + passthrough: backend may add keys without breaking the client.
  settingsSummary: z.object({
    currency: z.string().optional(),
    currencySymbol: z.string().optional(),
    currencyPosition: z.string().optional(),
    decimalSeparator: z.string().optional(),
    thousandSeparator: z.string().optional(),
    decimals: z.number().optional(),
    dateFormat: z.string().optional(),
    timeFormat: z.string().optional(),
    // 0 is Sunday.
    startOfWeek: z.number().optional(),
    // ConfirmationMode value: 'auto' | 'manual' | 'payment'.
    confirmationMode: z.string().optional(),
    // Gateway id → name, for payments already made too (PaymentMethods::names() in PHP).
    paymentMethods: z.record(z.string()).optional(),
  }).passthrough(),
  formFields: z.array(AddonFieldSchema).optional(),
  routing: z.object({
    routeRegistry: z.record(RouteEntrySchema),
    resolution: RouteResolutionSchema,
  }),
}).passthrough(); // allow future fields without breaking client

export type BootPayload = z.infer<typeof BootPayloadSchema>;
export type RouteResolution = z.infer<typeof RouteResolutionSchema>;
export type SerializedAppRoute = z.infer<typeof SerializedAppRouteSchema>;
export type RouteEntry = z.infer<typeof RouteEntrySchema>;

/**
 * Typed capability map for booking-related caps.
 *
 * This documents the shape returned by the (future) `useCapabilities()` hook —
 * the `minpin_` prefix is stripped by the hook when projecting from the raw
 * `BootPayload.viewer.capabilities` record (which uses the WP-cap-name keys:
 * `minpin_manage_bookings`, `minpin_read_bookings`, `minpin_manage_customers`,
 * `minpin_manage_payments`, `minpin_read_payments`, `minpin_read_customers_pii`,
 * plus the un-prefixed `manage_options`).
 *
 * Interface added in M0; the hook that produces this shape lands in M10
 * (access control + capability gating).
 *
 * All keys are optional booleans — absent key means cap not granted.
 */
export interface BookingCapabilities {
  manage_bookings?: boolean;
  read_bookings?: boolean;
  manage_customers?: boolean;
  manage_payments?: boolean;
  read_payments?: boolean;
  read_customers_pii?: boolean;
  manage_options?: boolean;
}
