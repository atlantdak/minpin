import type { FC } from 'react';
import type { ZodSchema } from 'zod';

export interface FeatureDescriptor<TViews extends Record<string, { params: ZodSchema }>> {
  moduleId: string;
  component: FC;
  views: TViews;
}

export type DescriptorParams<D> =
  D extends FeatureDescriptor<infer V>
    ? { [K in keyof V]: { view: K; params: V[K] extends { params: infer S } ? (S extends ZodSchema ? import('zod').z.infer<S> : never) : never } }[keyof V]
    : never;
