import { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { saveFile } from '@web/files/saveFile';
import { useCan } from '@web/capabilities/useCan';
import { useIsScopedViewer } from '@web/capabilities/useScopedViewer';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';

/** Everything kept about a customer as a file. `allowed` repeats the rule of CustomersController. */
export function useCustomerExport(customerId: number) {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const isScoped = useIsScopedViewer();
  const contacts = useCan('minpin_read_customers_pii');
  const payments = useCan('minpin_read_payments');
  const activity = useCan('minpin_view_activity_log');
  const [isPending, setIsPending] = useState(false);

  const run = async () => {
    setIsPending(true);
    try {
      const { blob, name } = await client.file('GET', `/customers/${customerId}/export`);
      const { addons = {} } = JSON.parse(await blob.text()) as { addons?: Record<string, { label: string; failed: boolean }> };
      saveFile(blob, name || `customer-${customerId}-export.json`);
      const failed = Object.values(addons).filter((addon) => addon.failed).map((addon) => addon.label);
      if (failed.length > 0) {
        addNotice('warning', sprintf(/* translators: %s: names of add-ons. */ __('The file is incomplete: the data of these add-ons is missing: %s.', 'minpin'), failed.join(', ')));
      } else {
        addNotice('success', __('The file with the customer’s data is ready.', 'minpin'));
      }
    } catch (error) {
      addNotice('error', error instanceof Error ? error.message : String(error));
    } finally {
      setIsPending(false);
    }
  };

  return { allowed: !isScoped && contacts && payments && activity, isPending, run: () => void run() };
}
