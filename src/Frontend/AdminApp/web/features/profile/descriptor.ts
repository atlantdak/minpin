import { z } from 'zod';
import type { FeatureDescriptor } from '@web/features/FeatureDescriptor';
import { ProfileFeature } from './ProfileFeature';

export const profileDescriptor = {
  moduleId: 'profile',
  component: ProfileFeature,
  views: {
    // The key from the email that confirms a new address (AccountLinks.php).
    edit: { params: z.object({ confirm_email: z.string().optional() }) },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;
