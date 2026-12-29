// src/Frontend/AdminApp/web/features/activity/descriptor.ts
import { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { ActivityFeature } from './ActivityFeature';

export const activityDescriptor = {
  moduleId: 'activity',
  component: ActivityFeature,
  views: {
    list: {
      params: z.object({
        // Lenient: the page itself drops what it cannot read.
        paged: z.string().optional(),
      }),
    },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type ActivityRoute = DescriptorParams<typeof activityDescriptor>;
