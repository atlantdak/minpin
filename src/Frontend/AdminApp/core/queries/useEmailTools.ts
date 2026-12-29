// src/Frontend/AdminApp/core/queries/useEmailTools.ts
//
// Client of the "Customer emails" tools: the catalog, the preview of an
// unsaved draft and the test email. None of them saves a setting. As in
// useSettings, the requests are exported apart from the hooks for tests.
// The owner's own notifications are made, changed and deleted here at once;
// their texts and switches are settings like all others.
import { useCallback, useRef } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, type RestClient } from '@core/api/restClient';
import {
  EmailCatalogSchema,
  EmailPreviewSchema,
  EmailTestResultSchema,
  OwnNotificationSchema,
  type EmailCatalog,
  type EmailPreview,
  type EmailTestResult,
  type OwnNotification,
} from '@core/schemas/emails.schema';
import type { SettingsValues } from '@core/schemas/settings.schema';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { EMAILS_KEY, invalidateSettings, readSettingsSaveError } from './useSettings';

const CATALOG_STALE_TIME = 5 * 60_000;
const PREVIEW_DELAY = 300;
/** Every pause in typing leaves a picture behind; they are not needed for long. */
const PREVIEW_GC_TIME = 60_000;

export function emailCatalogQuery(client: RestClient) {
  return {
    queryKey: [EMAILS_KEY, 'catalog'] as const,
    queryFn: async (): Promise<EmailCatalog> => EmailCatalogSchema.parse(await client.get<unknown>('/emails/catalog')),
    staleTime: CATALOG_STALE_TIME,
  };
}

export function useEmailCatalog(client: RestClient) {
  return useQuery(emailCatalogQuery(client));
}

export interface EmailPreviewOptions {
  /** Mark the blocks of the email design with `data-minpin-block`. */
  annotate?: boolean;
  /** Roughly as email apps show it in dark mode. */
  dark?: boolean;
}

/** The same draft gives the same string whatever order its fields were changed in. */
function draftKey(values: SettingsValues): string {
  return JSON.stringify(Object.fromEntries(Object.entries(values).sort(([a], [b]) => (a < b ? -1 : 1))));
}

export function emailPreviewQuery(
  client: RestClient,
  email: string,
  values: SettingsValues,
  { annotate = false, dark = false }: EmailPreviewOptions = {},
) {
  const draft = draftKey(values);
  return {
    queryKey: [EMAILS_KEY, 'preview', email, { annotate, dark }, draft] as const,
    queryFn: async (): Promise<EmailPreview> =>
      EmailPreviewSchema.parse(
        await client.post<unknown>('/emails/preview', { email, values: JSON.parse(draft) as SettingsValues, annotate, dark }),
      ),
  };
}

export interface EmailPreviewState {
  /** The last picture of this email; it stays while a new one loads or fails. */
  preview: EmailPreview | undefined;
  isUpdating: boolean;
  error: unknown;
  refetch: () => void;
}

/** The email as the draft makes it, asked for once the owner stops typing. */
export function useEmailPreview(
  client: RestClient,
  email: string,
  values: SettingsValues,
  options: EmailPreviewOptions = {},
): EmailPreviewState {
  const draft = draftKey(values);
  const settled = useDebouncedValue(draft, PREVIEW_DELAY);
  const query = useQuery({
    ...emailPreviewQuery(client, email, JSON.parse(settled) as SettingsValues, options),
    gcTime: PREVIEW_GC_TIME,
    // A second try helps with a server error, not with a rejected draft or a limit.
    retry: (failures, error) => failures < 1 && !(error instanceof ApiError && error.status < 500),
    placeholderData: (previous, previousQuery) => (previousQuery?.queryKey[2] === email ? previous : undefined),
  });

  const last = useRef<{ email: string; preview: EmailPreview } | null>(null);
  if (query.data) last.current = { email, preview: query.data };

  return {
    preview: last.current?.email === email ? last.current.preview : undefined,
    isUpdating: query.isFetching || draft !== settled,
    error: query.error,
    refetch: () => void query.refetch(),
  };
}

export interface SendTestEmailArgs {
  email: string;
  to: string;
  /** The changed settings of the group — the test shows them without saving. */
  values: SettingsValues;
}

export async function sendTestEmailRequest(client: RestClient, args: SendTestEmailArgs): Promise<EmailTestResult> {
  return EmailTestResultSchema.parse(await client.post<unknown>('/emails/test', args));
}

export function useSendTestEmail(client: RestClient) {
  return useMutation<EmailTestResult, unknown, SendTestEmailArgs>({
    mutationFn: (args) => sendTestEmailRequest(client, args),
  });
}

const OWN_PATH = '/emails/custom';

export type OwnNotificationInput = Omit<OwnNotification, 'id'>;

/** `id` null: a new one. */
export async function saveOwnNotification(client: RestClient, id: number | null, values: OwnNotificationInput): Promise<OwnNotification> {
  return OwnNotificationSchema.parse(
    await (id === null ? client.post<unknown>(OWN_PATH, values) : client.put<unknown>(`${OWN_PATH}/${id}`, values)),
  );
}

export async function deleteOwnNotification(client: RestClient, id: number): Promise<void> {
  await client.delete<unknown>(`${OWN_PATH}/${id}`);
}

/** Their fields are in the description of the settings, so all of that is read again. */
export function useRefreshNotifications(): () => Promise<void> {
  const qc = useQueryClient();
  return useCallback(() => invalidateSettings(qc), [qc]);
}

export type EmailToolError =
  | { kind: 'rate_limited'; retryAfter: number; message: string }
  | { kind: 'invalid'; message: string; fieldErrors: Record<string, string> }
  | { kind: 'other'; message: string };

const DEFAULT_RETRY_AFTER = 60;

export function emailToolError(error: unknown): EmailToolError {
  if (error instanceof ApiError && error.status === 429) {
    const seconds = Number(error.data?.retry_after);
    return { kind: 'rate_limited', retryAfter: seconds > 0 ? seconds : DEFAULT_RETRY_AFTER, message: error.message };
  }
  const read = readSettingsSaveError(error);
  return read.kind === 'invalid'
    ? { kind: 'invalid', message: read.message, fieldErrors: read.fieldErrors }
    : { kind: 'other', message: read.message };
}
