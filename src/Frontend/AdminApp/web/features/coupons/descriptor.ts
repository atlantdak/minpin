// src/Frontend/AdminApp/web/features/coupons/descriptor.ts
import { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { CouponsFeature } from './CouponsFeature';

export const couponsDescriptor = {
  moduleId: 'coupons',
  component: CouponsFeature,
  views: {
    list: {
      params: z.object({
        // Lenient: the page itself drops what it cannot read.
        search: z.string().optional(),
        paged: z.string().optional(),
      }),
    },
    new: { params: z.object({}) },
    edit: { params: z.object({}) },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type CouponsRoute = DescriptorParams<typeof couponsDescriptor>;
