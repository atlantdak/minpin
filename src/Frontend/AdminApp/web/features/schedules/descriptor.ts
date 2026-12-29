// src/Frontend/AdminApp/web/features/schedules/descriptor.ts
import { z } from 'zod';
import type { FeatureDescriptor } from '@web/features/FeatureDescriptor';
import { SchedulesFeature } from './SchedulesFeature';

export const schedulesDescriptor = {
  moduleId: 'schedules',
  component: SchedulesFeature,
  views: {
    editor: {
      params: z.object({ employee: z.coerce.number().int().optional() }),
    },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;
