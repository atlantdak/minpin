// src/Frontend/AdminApp/core/queries/usePreferences.ts
import React from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import type { ApiClient } from '../api/apiClient';
import type { UserPreferences } from '../schemas/preferences.schema';

// ---------------------------------------------------------------------------
// Context — carries the initialData (boot payload) and apiClient instance
// ---------------------------------------------------------------------------

export interface PreferencesContextValue {
  initialData: UserPreferences;
  apiClient: ApiClient;
}

export const PreferencesContext =
  React.createContext<PreferencesContextValue | null>(null);

export function usePreferencesInitialData(): PreferencesContextValue {
  const ctx = React.useContext(PreferencesContext);
  if (!ctx) {
    throw new Error(
      'usePreferences must be used within a PreferencesContext.Provider',
    );
  }
  return ctx;
}

// ---------------------------------------------------------------------------
// Query key
// ---------------------------------------------------------------------------

export const PREFERENCES_QUERY_KEY = ['preferences'] as const;

// ---------------------------------------------------------------------------
// usePreferences — reads /admin/preferences, seeded from boot payload
// ---------------------------------------------------------------------------

export function usePreferences() {
  const { initialData, apiClient } = usePreferencesInitialData();

  return useQuery<UserPreferences>({
    queryKey: PREFERENCES_QUERY_KEY,
    queryFn: () => apiClient.get<UserPreferences>('/admin/preferences'),
    initialData,
  });
}

// ---------------------------------------------------------------------------
// useMutatePreferences — PATCH /admin/preferences with optimistic update
// ---------------------------------------------------------------------------

export function useMutatePreferences() {
  const { apiClient } = usePreferencesInitialData();
  const queryClient = useQueryClient();

  return useMutation<
    UserPreferences,
    Error,
    Partial<UserPreferences>,
    { previous: UserPreferences | undefined }
  >({
    mutationFn: (patch: Partial<UserPreferences>) =>
      apiClient.patch<UserPreferences>('/admin/preferences', patch),

    onMutate: async (patch) => {
      // Cancel in-flight queries so they don't overwrite our optimistic update
      await queryClient.cancelQueries({ queryKey: PREFERENCES_QUERY_KEY });

      const previous =
        queryClient.getQueryData<UserPreferences>(PREFERENCES_QUERY_KEY);

      // Optimistic update
      queryClient.setQueryData<UserPreferences>(
        PREFERENCES_QUERY_KEY,
        (old) => ({ ...(old ?? {}), ...patch } as UserPreferences),
      );

      return { previous };
    },

    onError: (_err, _patch, context) => {
      // Rollback to previous value
      if (context?.previous !== undefined) {
        queryClient.setQueryData(PREFERENCES_QUERY_KEY, context.previous);
      }
    },

    onSettled: () => {
      queryClient.invalidateQueries({ queryKey: PREFERENCES_QUERY_KEY });
    },
  });
}
