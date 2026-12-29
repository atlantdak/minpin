// src/Frontend/AdminApp/web/shell/activity/activityPresentation.ts
//
// Shared item presentation for the bell (ActivityBell) and the full
// history page (features/activity/ActivityPage) — same title
// derivation and customer/service subtitle, so the two surfaces read as one
// visual language rather than two independent implementations.
import { sprintf, __ } from '@wordpress/i18n';
import type { ActivityItem, ActivityType } from '@core/schemas/activity.schema';

const ITEM_TITLE: Record<ActivityType, (bookingId: number) => string> = {
  booking_new: (id) => sprintf(__('New booking #%d', 'minpin'), id),
  booking_cancelled: (id) => sprintf(__('Booking #%d cancelled', 'minpin'), id),
  booking_paid: (id) => sprintf(__('Booking #%d paid', 'minpin'), id),
};

export function activityItemTitle(item: ActivityItem): string {
  return ITEM_TITLE[item.type](item.booking_id);
}

export function activityItemSubtitle(item: ActivityItem): string | null {
  const parts = [item.customer_name, item.service_name].filter(
    (part): part is string => Boolean(part && part.trim().length > 0),
  );
  return parts.length > 0 ? parts.join(' · ') : null;
}
