// src/Frontend/AdminApp/web/hooks/useDelayedFlag.ts
import { useEffect, useState } from 'react';

/** True once `active` has stayed true for `delayMs`; false again the moment it turns false. */
export function useDelayedFlag(active: boolean, delayMs = 250): boolean {
  const [elapsed, setElapsed] = useState(false);
  useEffect(() => {
    setElapsed(false);
    if (!active) return undefined;
    const timer = setTimeout(() => setElapsed(true), delayMs);
    return () => clearTimeout(timer);
  }, [active, delayMs]);
  return active && elapsed;
}
