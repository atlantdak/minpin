import { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { AnalyticsFeature } from './AnalyticsFeature';

const text = z.string().optional();

export const analyticsDescriptor = {
  moduleId: 'analytics',
  component: AnalyticsFeature,
  views: {
    report: {
      params: z.object({
        period: text, from: text, to: text, group: text, compare: text,
        service: text, employee: text, location: text, status: text,
        show: text, by: text, currency: text,
      }),
    },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type AnalyticsRoute = DescriptorParams<typeof analyticsDescriptor>;
