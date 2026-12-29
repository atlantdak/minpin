// src/Frontend/AdminApp/core/utils/breakpoints.ts
export const BREAKPOINTS = {
  mobile: 768,
  tablet: 1024,
  desktop: 1024,
} as const;

export type BreakpointName = 'mobile' | 'tablet' | 'desktop';
