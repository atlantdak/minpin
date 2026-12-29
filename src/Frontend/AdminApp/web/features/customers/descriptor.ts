// src/Frontend/AdminApp/web/features/customers/descriptor.ts
import { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { CustomersFeature } from './CustomersFeature';

/**
 * Detail view: no required params — the customer id is carried in
 * route.entityId (mapped from ?id=N in the URL serializer), same convention
 * as bookingsDescriptor's detail view.
 */
const detailParams = z.object({}).passthrough();

export const customersDescriptor = {
  moduleId: 'customers',
  component: CustomersFeature,
  views: {
    list: {
      params: z.object({
        // Lenient: the page itself drops what it cannot read.
        search: z.string().optional(),
        paged: z.string().optional(),
      }),
    },
    detail: { params: detailParams },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type CustomersRoute = DescriptorParams<typeof customersDescriptor>;
