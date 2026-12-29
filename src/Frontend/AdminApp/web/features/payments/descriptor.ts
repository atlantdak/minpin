import { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { PaymentsFeature } from './PaymentsFeature';

export const paymentsDescriptor = {
  moduleId: 'payments',
  component: PaymentsFeature,
  views: {
    list: {
      params: z.object({
        search: z.string().optional(),
        method: z.string().optional(),
        status: z.string().optional(),
        period: z.string().optional(),
        from: z.string().optional(),
        to: z.string().optional(),
        sort: z.string().optional(),
        paged: z.coerce.number().int().min(1).optional(),
      }),
    },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type PaymentsRoute = DescriptorParams<typeof paymentsDescriptor>;
