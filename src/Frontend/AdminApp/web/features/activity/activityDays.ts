// activityDays.ts — a page of the activity history split by the day it happened, in the site time zone.
import { __ } from '@wordpress/i18n';
import type { ActivityItem } from '@core/schemas/activity.schema';
import { utcIsoToSiteWallTime } from '@core/time/siteTime';
import { siteClock } from '@core/time/siteClock';

export interface ActivityDay {
  key: string;
  /** "Today", "Yesterday", "Monday, December 21". */
  title: string;
  items: ActivityItem[];
}

const DAY_MS = 86_400_000;

function dayOf(iso: string, timeZone: string): string {
  try {
    return utcIsoToSiteWallTime(iso, timeZone).date;
  } catch {
    return iso.slice(0, 10);
  }
}

/** Newest first, as the server sends them. */
export function groupActivityByDay(
  items: readonly ActivityItem[],
  { timeZone, locale, now }: { timeZone: string; locale: string; now: Date },
): ActivityDay[] {
  const today = dayOf(now.toISOString(), timeZone);
  const yesterday = new Date(Date.parse(`${today}T12:00:00Z`) - DAY_MS).toISOString().slice(0, 10);
  const days = new Map<string, ActivityItem[]>();
  for (const item of items) {
    const day = dayOf(item.occurred_at_gmt, timeZone);
    days.set(day, [...(days.get(day) ?? []), item]);
  }
  return [...days].map(([key, dayItems]) => ({ key, items: dayItems, title: title(key) }));

  function title(day: string): string {
    if (day === today) return __('Today', 'minpin');
    if (day === yesterday) return __('Yesterday', 'minpin');
    return new Date(`${day}T12:00:00Z`).toLocaleDateString(locale, {
      timeZone: 'UTC', weekday: 'long', month: 'long', day: 'numeric',
      ...(day.slice(0, 4) !== today.slice(0, 4) ? { year: 'numeric' as const } : {}),
    });
  }
}

/** "14:05" or "2:05 pm" on the site clock, for a row under its day. */
export function activityClock(iso: string, timeZone: string): string {
  return siteClock(iso, timeZone) ?? '';
}
