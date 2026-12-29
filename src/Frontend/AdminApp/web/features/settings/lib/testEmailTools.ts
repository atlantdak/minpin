// Stand-ins for the email tools hooks, for tests only (TanStack hooks do not
// come up in this Preact test setup, see testSettingsQueries.ts). A test sets
// what they answer in `emailTools` and reads what was asked.
//
//   vi.mock('@core/queries/useEmailTools', async (importOriginal) => ({
//     ...(await importOriginal<typeof import('@core/queries/useEmailTools')>()),
//     ...(await import('../lib/testEmailTools')).fakeEmailToolHooks,
//   }));
import { vi } from 'vitest';
import type { EmailCatalog, EmailPreview, EmailTestResult } from '@core/schemas/emails.schema';
import type { SettingsValues } from '@core/schemas/settings.schema';
import type { EmailPreviewOptions, SendTestEmailArgs } from '@core/queries/useEmailTools';
import { TEST_CATALOG } from '@core/schemas/testEmailCatalog';

interface Tools {
  catalog: EmailCatalog | undefined;
  catalogError: unknown;
  refetchCatalog: ReturnType<typeof vi.fn<() => void>>;
  preview: (email: string, values: SettingsValues) => EmailPreview | undefined;
  previewError: unknown;
  /** The draft of the last preview asked for. */
  previewValues: SettingsValues;
  /** The email and the options of the last preview asked for. */
  previewEmail: string;
  previewOptions: EmailPreviewOptions;
  sendTest: ReturnType<typeof vi.fn<(args: SendTestEmailArgs) => Promise<EmailTestResult>>>;
}

const initial = (): Tools => ({
  catalog: TEST_CATALOG,
  catalogError: null,
  refetchCatalog: vi.fn<() => void>(),
  preview: (email, values) => ({
    subject: String(values[`${email}_subject`] || 'Clara Wellness Studio - Booking #1001'),
    snippet: 'Dear Alex Sample,',
    html: '<!DOCTYPE html><html><head></head><body>Dear Alex Sample,</body></html>',
  }),
  previewError: null,
  previewValues: {},
  previewEmail: '',
  previewOptions: {},
  sendTest: vi.fn(async (args: SendTestEmailArgs) => ({ sent: true, to: args.to })),
});

export const emailTools: Tools = initial();

export function resetEmailTools(): void {
  Object.assign(emailTools, initial());
}

export const fakeEmailToolHooks = {
  useEmailCatalog: () => ({
    data: emailTools.catalog,
    isError: emailTools.catalogError !== null,
    error: emailTools.catalogError,
    refetch: emailTools.refetchCatalog,
  }),
  useEmailPreview: (_client: unknown, email: string, values: SettingsValues, options: EmailPreviewOptions = {}) => {
    Object.assign(emailTools, { previewValues: values, previewEmail: email, previewOptions: options });
    return { preview: emailTools.preview(email, values), isUpdating: false, error: emailTools.previewError, refetch: vi.fn() };
  },
  useSendTestEmail: () => ({ mutateAsync: emailTools.sendTest }),
  useRefreshNotifications: () => async () => undefined,
};
