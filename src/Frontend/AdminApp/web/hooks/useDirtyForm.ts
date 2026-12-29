import { useState, useMemo } from 'react';

/**
 * Tracks whether a form has unsaved changes relative to a saved baseline.
 * Comparison is via JSON.stringify — suitable for plain objects and arrays.
 * Call reset(newSaved) after a successful save to update the baseline.
 */
export function useDirtyForm<T>(formState: T, initialSaved: T) {
  const [savedBaseline, setSavedBaseline] = useState<T>(initialSaved);

  const isDirty = useMemo(
    () => JSON.stringify(formState) !== JSON.stringify(savedBaseline),
    [formState, savedBaseline],
  );

  const reset = (newSaved?: T) => {
    setSavedBaseline(newSaved !== undefined ? newSaved : formState);
  };

  return { isDirty, reset };
}
