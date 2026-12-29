import { useState, useCallback, useRef } from 'react';
import { usePreferences, useMutatePreferences } from '@core/queries/usePreferences';

const PREF_KEY = 'bookingsSplitRatio' as const;
const DEFAULT_RATIO = 0.35;
const MIN = 0.2;
const MAX = 0.8;
const DEBOUNCE_MS = 1000;

function clamp(v: number): number {
  return Math.min(MAX, Math.max(MIN, v));
}

/**
 * Manages the bookings split-view ratio with:
 * - Initial value from user preferences (falls back to DEFAULT_RATIO)
 * - Clamped to [0.2, 0.8]
 * - Debounced persistence via useMutatePreferences (1 s)
 *
 * Returns [ratio, setRatio] — same shape as useState.
 */
export function useSplitRatio(): [number, (next: number) => void] {
  const { data: prefs } = usePreferences();
  const { mutate } = useMutatePreferences();

  const stored = (prefs as Record<string, unknown>)?.[PREF_KEY];
  const initial = typeof stored === 'number' ? clamp(stored) : DEFAULT_RATIO;

  const [ratio, setRatioState] = useState<number>(initial);
  const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  const setRatio = useCallback(
    (next: number) => {
      const clamped = clamp(next);
      setRatioState(clamped);
      if (debounceRef.current) clearTimeout(debounceRef.current);
      debounceRef.current = setTimeout(
        () => mutate({ [PREF_KEY]: clamped }),
        DEBOUNCE_MS,
      );
    },
    [mutate],
  );

  return [ratio, setRatio];
}
