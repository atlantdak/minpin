// GET minpin/v1/reports/analytics and /reports/analytics/slice (AnalyticsController.php).
// Money is in hundredths of the currency; `null` is a number the viewer may not read, or a share of nothing.
import { z } from 'zod';

const count = z.number().int();
const series = z.array(count);

/** PHP writes an object with number-like or no keys as an array. */
const byStatus = <T extends z.ZodTypeAny>(value: T) => z.preprocess((v) => (Array.isArray(v) ? {} : v), z.record(value));

export const AnalyticsMoneySchema = z.object({
  currency: z.string(),
  received: count,
  refunded: count,
  revenue: count,
  paid_bookings: count,
  average: count.nullable(),
  discount: count,
  series: z.object({ revenue: series, discount: series }),
});

export const AnalyticsNumbersSchema = z.object({
  from: z.string(),
  to: z.string(),
  group: z.enum(['hour', 'day', 'week', 'month', 'quarter', 'year']),
  parts: z.array(z.object({ from: z.string(), to: z.string() })),
  visits: count,
  statuses: byStatus(count),
  cancelled_rate: z.number().nullable(),
  no_show_rate: z.number().nullable(),
  booked_minutes: count,
  working_minutes: count,
  utilization: z.number().nullable(),
  new_customers: count,
  returning_customers: count,
  coupon_uses: count,
  payments: count.nullable(),
  money: z.array(AnalyticsMoneySchema).nullable(),
  series: z.object({
    statuses: byStatus(series),
    booked_minutes: series,
    utilization: z.array(z.number().nullable()).nullable(),
    new_customers: series,
    returning_customers: series,
    coupon_uses: series,
    payments: series.nullable(),
  }),
});
export type AnalyticsNumbers = z.infer<typeof AnalyticsNumbersSchema>;
export type AnalyticsGroup = AnalyticsNumbers['group'];

const OptionSchema = z.array(z.object({ id: count, label: z.string() }));

export const AnalyticsSchema = z.object({
  period: AnalyticsNumbersSchema,
  previous: AnalyticsNumbersSchema.nullable(),
  options: z.object({ service: OptionSchema, employee: OptionSchema, location: OptionSchema }),
  definitions: z.record(z.string()),
});
export type Analytics = z.infer<typeof AnalyticsSchema>;

const SliceMoneySchema = z.object({ currency: z.string(), received: count, refunded: count, revenue: count, discount: count });

export const SliceRowSchema = z.object({
  key: z.string(),
  label: z.string(),
  visits: count.nullable(),
  cancelled_rate: z.number().nullable(),
  no_show_rate: z.number().nullable(),
  booked_minutes: count.nullable(),
  working_minutes: count.nullable(),
  utilization: z.number().nullable(),
  coupon_uses: count.nullable(),
  payments: count.nullable(),
  money: z.array(SliceMoneySchema).nullable(),
  previous: z.object({ visits: count.nullable(), money: z.array(SliceMoneySchema).nullable() }).nullable(),
});
export type SliceRow = z.infer<typeof SliceRowSchema>;
export const SliceSchema = z.object({ rows: z.array(SliceRowSchema) });
