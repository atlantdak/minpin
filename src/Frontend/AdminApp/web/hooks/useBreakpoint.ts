// src/Frontend/AdminApp/web/hooks/useBreakpoint.ts
import { useEffect, useState } from 'react';
import { BREAKPOINTS } from '@core/utils/breakpoints';

type Breakpoint = 'mobile' | 'tablet' | 'desktop';

function compute(): Breakpoint {
  const w = window.innerWidth;
  if (w >= BREAKPOINTS.desktop) return 'desktop';
  if (w >= BREAKPOINTS.mobile) return 'tablet';
  return 'mobile';
}

export function useBreakpoint(): Breakpoint {
  const [bp, setBp] = useState<Breakpoint>(() =>
    typeof window === 'undefined' ? 'desktop' : compute()
  );

  useEffect(() => {
    const onResize = () => setBp(compute());
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, []);

  return bp;
}
