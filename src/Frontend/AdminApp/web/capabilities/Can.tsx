// src/Frontend/AdminApp/web/capabilities/Can.tsx
import React from 'react';
import { useCan } from './useCan';

interface Props {
  capability: string;
  fallback?: React.ReactNode;
  children: React.ReactNode;
}

export function Can({ capability, fallback = null, children }: Props) {
  return useCan(capability) ? <>{children}</> : <>{fallback}</>;
}
