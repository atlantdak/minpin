// src/Frontend/AdminApp/core/schemas/preferences.schema.ts
import { z } from 'zod';

export const DensitySchema = z.enum(['comfortable', 'compact']);
// Three states, not two: 'auto' means NO data-theme attribute on <html>,
// so prefers-color-scheme decides. Mirrors UserPreferencesSchema::VALID_THEMES.
export const ThemeModeSchema = z.enum(['auto', 'light', 'dark']);
export const CalendarViewSchema = z.enum(['day', 'week', 'month']);

export const UserPreferencesSchema = z.object({
  density: DensitySchema.optional(),
  theme: ThemeModeSchema.optional(),
  preferredCalendarView: CalendarViewSchema.optional(),
  dashboardLayout: z.any().nullable().optional(),
  hiddenTips: z.array(z.string()).optional(),
  lastVisitedModule: z.string().nullable().optional(),
  listPrefs: z.record(z.any()).optional(),
  // Bookings UI keys (added in 5b-3b M0)
  bookingsSplitRatio: z.number().optional(),
  bookingsAuditLogExpanded: z.boolean().optional(),
  // Activity bell subscriptions (admin-stage2 Task 4). Mirrors
  // UserPreferencesSchema::NOTIFICATION_TYPE_KEYS; missing keys default true.
  activityTypes: z.object({
    booking_new: z.boolean().optional(),
    booking_cancelled: z.boolean().optional(),
    booking_paid: z.boolean().optional(),
  }).optional(),
  // Saved bookings-list views. Mirrors
  // UserPreferencesSchema::normalizeSavedViews() — filters is a loose record
  // here; PresetFields shape is enforced client-side by useSavedViews.ts.
  bookingsSavedViews: z.array(z.object({
    id: z.string(),
    label: z.string(),
    filters: z.record(z.any()),
  })).optional(),
}).passthrough();

export type UserPreferences = z.infer<typeof UserPreferencesSchema>;
export type ThemeMode = z.infer<typeof ThemeModeSchema>;
