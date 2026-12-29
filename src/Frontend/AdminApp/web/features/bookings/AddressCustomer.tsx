import { useEffect } from 'react';
import { useCustomer } from '@core/queries/useCustomers';
import { useRestClient } from '@web/providers/RestClientProvider';
import type { CustomerEntity } from '@core/schemas/customer.schema';

/** Loads the customer named in the address ("New booking" on a customer's page) and hands them over once. */
export function AddressCustomer({ id, onLoad }: { id: number; onLoad: (customer: CustomerEntity) => void }) {
  const { data } = useCustomer(useRestClient(), id);

  useEffect(() => {
    if (!data || data.is_erased) return;
    onLoad({
      ...data,
      first_name: data.first_name ?? '',
      last_name: data.last_name ?? '',
      date_created_gmt: data.date_created_gmt ?? null,
      date_modified_gmt: data.date_modified_gmt ?? null,
    });
    // Once per customer: a refetch must not bring back somebody the user has changed.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data?.id]);

  return null;
}
