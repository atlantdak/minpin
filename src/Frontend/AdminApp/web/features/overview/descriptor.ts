// src/Frontend/AdminApp/web/features/overview/descriptor.ts
import { z } from 'zod';
import type { FeatureDescriptor } from '@web/features/FeatureDescriptor';
import { OverviewPage } from './OverviewPage';

export const homeDescriptor = {
  moduleId: 'home',
  component: OverviewPage,
  views: { overview: { params: z.object({}) } },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;
