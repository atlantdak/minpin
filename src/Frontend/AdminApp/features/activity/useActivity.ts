// src/Frontend/AdminApp/features/activity/useActivity.ts
//
// The activity bell's data layer. Same admin routes and
// client/nonce pattern as usePreferences.ts (ApiClient via ApiClientProvider,
// which already prefixes every path with /minpin/v1 — see apiClient.ts).
import { useMutation, useQuery, useQueryClient, keepPreviousData } from '@tanstack/react-query';
import { useApiClient } from '@web/providers/ApiClientProvider';
import {
  ActivityFeedSchema,
  ActivityHistorySchema,
  type MarkActivityReadRequest,
  type ActivityFeed,
  type ActivityHistory,
} from '@core/schemas/activity.schema';

export const ACTIVITY_QUERY_KEY = ['activity'] as const;

const ENDPOINT = '/admin/activity';
const READ_ENDPOINT = `${ENDPOINT}/read`;
const HISTORY_ENDPOINT = `${ENDPOINT}/history`;

/** 60s poll (brief) — cheap enough for a small feed, and refetchOnWindowFocus
 * covers the common "came back to the tab" case in between polls. */
const POLL_INTERVAL_MS = 60_000;

export function useActivity() {
  const apiClient = useApiClient();

  return useQuery<ActivityFeed>({
    queryKey: ACTIVITY_QUERY_KEY,
    queryFn: async () => ActivityFeedSchema.parse(await apiClient.get<unknown>(ENDPOINT)),
    refetchInterval: POLL_INTERVAL_MS,
    refetchOnWindowFocus: true,
  });
}

export function useMarkActivityRead() {
  const apiClient = useApiClient();
  const queryClient = useQueryClient();

  return useMutation<ActivityFeed, Error, MarkActivityReadRequest>({
    mutationFn: async (body) =>
      ActivityFeedSchema.parse(await apiClient.post<unknown>(READ_ENDPOINT, body)),
    // The response already reflects the write (Task 4: "returns the same
    // payload shape as GET, recomputed after the write") — write it straight
    // into the cache instead of refetching.
    onSuccess: (data) => {
      queryClient.setQueryData(ACTIVITY_QUERY_KEY, data);
    },
  });
}

/** Used after a `activityTypes` preferences change so the feed reflects the
 * new subscription set (a plain refetch, not a cache write — the preferences
 * mutation, not this hook, owns that response). */
export function useInvalidateActivity() {
  const queryClient = useQueryClient();
  return () => queryClient.invalidateQueries({ queryKey: ACTIVITY_QUERY_KEY });
}

/**
 * Full activity event history (ActivityPage): every activity event, read
 * ones included, newest first, plain page/per_page pagination — unlike the
 * bell's feed, which only ever carries unread items.
 */
export function useActivityHistory(page: number, perPage: number) {
  const apiClient = useApiClient();

  return useQuery<ActivityHistory>({
    queryKey: ['activity', 'history', page, perPage],
    queryFn: async () => {
      const qs = new URLSearchParams({ page: String(page), per_page: String(perPage) }).toString();
      return ActivityHistorySchema.parse(await apiClient.get<unknown>(`${HISTORY_ENDPOINT}?${qs}`));
    },
    // Keep the previous page's rows visible while the next page loads,
    // instead of flashing a loading state on every click (same option the
    // bookings list uses for its own pagination — see booking-queries.ts).
    placeholderData: keepPreviousData,
  });
}

/** Invalidates every history page in the cache (all page/per_page variants) —
 * used after "Mark all as read" so history rows re-render as read. */
export function useInvalidateActivityHistory() {
  const queryClient = useQueryClient();
  return () => queryClient.invalidateQueries({ queryKey: ['activity', 'history'] });
}
