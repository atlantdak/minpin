// src/Frontend/AdminApp/web/features/overview/registry.ts
//
// Widget registry + default layout spec. Future-ready for hide/show + DnD:
// each slot is just a plain record; rearranging the array rearranges the grid.

/** From here the cards stand side by side and the day is a timeline. admin-work.css repeats the number. */
export const WIDE = '(min-width: 1001px)';

export interface WidgetSlot {
  widgetId: string;
  /** Columns of 12 when the page is WIDE. Narrower, everything stacks. */
  colSpan: 4 | 8 | 12;
  hidden?: boolean;
}

export const DEFAULT_LAYOUT: WidgetSlot[] = [
  { widgetId: 'kpi-strip',       colSpan: 12 },
  { widgetId: 'today-schedule',  colSpan: 12 },
  { widgetId: 'quick-access',    colSpan: 12 },
  { widgetId: 'revenue-chart',   colSpan: 8  },
  { widgetId: 'waiting',         colSpan: 4  },
  { widgetId: 'capacity-donut',  colSpan: 12 },
  { widgetId: 'recent-bookings', colSpan: 8  },
  { widgetId: 'activities',      colSpan: 4  },
];

/**
 * On one column the order is what matters most first: what needs an answer goes before the day.
 * The order of the page itself changes, not only its look, so the keyboard and a screen reader follow.
 */
export function layoutFor(wide: boolean): WidgetSlot[] {
  if (wide) return DEFAULT_LAYOUT;
  const waiting = DEFAULT_LAYOUT.filter((s) => s.widgetId === 'waiting');
  const others = DEFAULT_LAYOUT.filter((s) => s.widgetId !== 'waiting');
  return [others[0], ...waiting, ...others.slice(1)];
}

export const COL_SPAN_CLASS: Record<WidgetSlot['colSpan'], string> = {
  4: 'ov-span-4',
  8: 'ov-span-8',
  12: 'ov-span-12',
};
