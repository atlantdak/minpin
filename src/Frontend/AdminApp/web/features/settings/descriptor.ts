// src/Frontend/AdminApp/web/features/settings/descriptor.ts
import type { z } from 'zod';
import type { FeatureDescriptor, DescriptorParams } from '@web/features/FeatureDescriptor';
import { SettingsFeature } from './SettingsFeature';
import { SETTINGS_LIST_PARAMS } from './routeParams';

// The open section lives in `route.tab` (supportedTabs of the settings route).
export const settingsDescriptor = {
  moduleId: 'settings',
  component: SettingsFeature,
  views: {
    list: {
      params: SETTINGS_LIST_PARAMS,
    },
  },
} as const satisfies FeatureDescriptor<Record<string, { params: z.ZodSchema }>>;

export type SettingsRoute = DescriptorParams<typeof settingsDescriptor>;
