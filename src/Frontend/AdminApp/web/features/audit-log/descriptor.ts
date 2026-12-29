import { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { AuditLogFeature } from './AuditLogFeature';

export const auditLogDescriptor = {
  moduleId: 'audit-log',
  component: AuditLogFeature,
  views: {
    list: {
      params: z.object({
        // Not `action`: wp-admin runs a hook named after that parameter.
        author: z.string().optional(),
        record: z.string().optional(),
        act: z.string().optional(),
        from: z.string().optional(),
        to: z.string().optional(),
        paged: z.coerce.number().int().min(1).optional(),
      }),
    },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type AuditLogRoute = DescriptorParams<typeof auditLogDescriptor>;
