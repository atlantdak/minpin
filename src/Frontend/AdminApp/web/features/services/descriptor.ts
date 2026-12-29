// src/Frontend/AdminApp/web/features/services/descriptor.ts
import { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { ServicesFeature } from './ServicesFeature';

export const servicesDescriptor = {
  moduleId: 'services',
  component: ServicesFeature,
  views: {
    list: {
      params: z.object({
        // Lenient: the page itself drops what it cannot read.
        search: z.string().optional(),
        status: z.string().optional(),
        category: z.string().optional(),
      }),
    },
    new: { params: z.object({}) },
    edit: { params: z.object({}) },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type ServicesRoute = DescriptorParams<typeof servicesDescriptor>;
