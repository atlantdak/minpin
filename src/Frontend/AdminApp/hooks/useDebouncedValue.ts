import { useState, useEffect } from 'react';

/**
 * Returns a debounced copy of `value` that only updates after `ms` ms of inactivity.
 * Pure hook — no side effects beyond setState + setTimeout.
 */
export function useDebouncedValue<T>(value: T, ms: number): T {
  const [debounced, setDebounced] = useState<T>(value);

  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), ms);
    return () => clearTimeout(timer);
  }, [value, ms]);

  return debounced;
}
