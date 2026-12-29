import { __ } from '@core/i18n';
import { z } from 'zod';

export const CouponEntitySchema = z.object({
  id: z.number(),
  code: z.string(),
  description: z.string().nullable().optional(),
  discount_type: z.enum(['percentage', 'fixed']),
  amount: z.string(),
  currency: z.string().nullable().optional(),
  service_ids: z.array(z.number()).optional().default([]),
  date_expires: z.string().nullable().optional(),
  min_date: z.string().nullable().optional(),
  max_date: z.string().nullable().optional(),
  max_usage: z.number().nullable().optional(),
  usage_count: z.number().optional().default(0),
  date_created: z.string().nullable().optional(),
  date_created_gmt: z.string().nullable().optional(),
  date_modified_gmt: z.string().nullable().optional(),
}).passthrough();

export type CouponEntity = z.infer<typeof CouponEntitySchema>;

export interface CouponFormData {
  code?: string;
  description?: string | null;
  discount_type?: 'percentage' | 'fixed';
  amount?: string;
  currency?: string | null;
  service_ids?: number[];
  date_expires?: string | null;
  min_date?: string | null;
  max_date?: string | null;
  max_usage?: number | null;
}

// PRESERVE couponFormSchema and COUPON_DEFAULTS verbatim — form consumers rely on exact shape.
export const couponFormSchema = z.object({
  code: z.string().trim(),
  description: z.string(),
  discount_type: z.enum(['percentage', 'fixed']),
  amount: z.string().refine(
    (v) => v !== '' && !Number.isNaN(Number(v)) && Number(v) >= 0,
    __('Amount must be a non-negative number', 'minpin'),
  ),
  service_ids: z.array(z.number()),
  date_expires: z.string(),
  min_date: z.string(),
  max_date: z.string(),
  max_usage: z.string().refine(
    (v) => v === '' || (!Number.isNaN(Number(v)) && Number.isInteger(Number(v)) && Number(v) >= 0),
    __('Must be a whole number', 'minpin'),
  ),
}).refine((v) => v.min_date === '' || v.max_date === '' || v.min_date <= v.max_date, {
  message: __('This day is before the first one', 'minpin'),
  path: ['max_date'],
});

export type CouponFormValues = z.infer<typeof couponFormSchema>;

export const COUPON_DEFAULTS: CouponFormValues = {
  code: '',
  description: '',
  discount_type: 'fixed',
  amount: '',
  service_ids: [],
  date_expires: '',
  min_date: '',
  max_date: '',
  max_usage: '',
};

// Form values (strings for empty-able numeric fields) → API payload.
export function fromFormValues(values: CouponFormValues): CouponFormData {
  return {
    code: values.code || undefined,
    description: values.description,
    discount_type: values.discount_type,
    amount: values.amount,
    service_ids: values.service_ids,
    date_expires: values.date_expires || null,
    min_date: values.min_date || null,
    max_date: values.max_date || null,
    max_usage: values.max_usage === '' ? null : Number(values.max_usage),
  };
}

export interface CouponValidateRequest {
  code: string;
  service_ids: number[];
  customer_email?: string;
}

export interface CouponValidateSuccess {
  valid: true;
  discount: string;
  discount_type: 'percentage' | 'fixed';
  applies_to: number[];
}

export function toRequestPayload(data: CouponFormData): Record<string, unknown> {
  const keys: (keyof CouponFormData)[] = [
    'code', 'description', 'discount_type', 'amount', 'currency',
    'service_ids', 'date_expires', 'min_date', 'max_date', 'max_usage',
  ];
  const out: Record<string, unknown> = {};
  for (const k of keys) {
    if (k in data) out[k] = data[k];
  }
  return out;
}
