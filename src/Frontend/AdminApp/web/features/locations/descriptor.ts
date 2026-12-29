// src/Frontend/AdminApp/web/features/locations/descriptor.ts
import { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { LocationsFeature } from './LocationsFeature';

export const locationsDescriptor = {
  moduleId: 'locations',
  component: LocationsFeature,
  views: {
    list: {
      params: z.object({
        // Lenient: the page itself drops what it cannot read.
        search: z.string().optional(),
        status: z.string().optional(),
      }),
    },
    new: { params: z.object({}) },
    edit: { params: z.object({}) },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type LocationsRoute = DescriptorParams<typeof locationsDescriptor>;
