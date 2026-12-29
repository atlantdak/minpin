// src/Frontend/AdminApp/core/queries/useEmployeeAccount.ts
//
// Link / unlink the WordPress account of an employee (capability spec D6).
// The link grants a booking scope, so it is never part of the employee
// payload: it goes through its own audited route,
// POST|DELETE /minpin/v1/employees/{id}/account.
// Uses RestClient from @core/api/restClient — no @wordpress/* imports, no DOM.
//
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';

const QUERY_KEY = 'employees';
const ENDPOINT = '/employees';

export interface LinkEmployeeAccountArgs {
  id: number;
  wp_user_id: number;
}

export interface LinkableAccount {
  id: number;
  name: string;
  /** null for a viewer who may not list the users of WordPress. */
  email: string | null;
  /** Whom the account is linked to already. */
  employee: { id: number; name: string } | null;
}

export interface LinkableAccounts {
  by_email: boolean;
  items: LinkableAccount[];
}

/** Users of the site by a part of the name or email, or by "#12". Only for a viewer who may link. */
export function useLinkableAccounts(client: RestClient, search: string, enabled: boolean) {
  return useQuery<LinkableAccounts>({
    queryKey: [QUERY_KEY, 'linkable-accounts', search],
    queryFn: () => client.get<LinkableAccounts>(`${ENDPOINT}/linkable-accounts?search=${encodeURIComponent(search)}`),
    enabled,
    staleTime: 0,
  });
}

export function useLinkEmployeeAccount(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<unknown, Error, LinkEmployeeAccountArgs>({
    mutationFn: ({ id, wp_user_id }) =>
      client.post<unknown>(`${ENDPOINT}/${id}/account`, { wp_user_id }),
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}

export function useUnlinkEmployeeAccount(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<unknown, Error, number>({
    mutationFn: (id) => client.delete<unknown>(`${ENDPOINT}/${id}/account`),
    onSuccess: () => qc.invalidateQueries({ queryKey: [QUERY_KEY] }),
  });
}
