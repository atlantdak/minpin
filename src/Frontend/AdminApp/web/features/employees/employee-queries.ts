// Web-level query hooks that inject RestClient from context.
// Thin wrappers around @core/queries/useEmployees.
import { useRestClient } from '@web/providers/RestClientProvider';
import {
  useEmployees as _useEmployees,
  useEmployee as _useEmployee,
  useCreateEmployee as _useCreateEmployee,
  useUpdateEmployee as _useUpdateEmployee,
  useDeleteEmployee as _useDeleteEmployee,
} from '@core/queries/useEmployees';
import {
  useLinkableAccounts as _useLinkableAccounts,
  useLinkEmployeeAccount as _useLinkEmployeeAccount,
  useUnlinkEmployeeAccount as _useUnlinkEmployeeAccount,
} from '@core/queries/useEmployeeAccount';
import {
  useEmployeeCalendar as _useEmployeeCalendar,
  useCalendarAction as _useCalendarAction,
} from '@core/queries/useEmployeeCalendar';

export function useEmployees(params: Record<string, string | number | boolean | undefined> = {}, options?: { keepRows?: boolean; enabled?: boolean }) {
  return _useEmployees(useRestClient(), params, options);
}

export function useEmployee(id: number | undefined) {
  return _useEmployee(useRestClient(), id);
}

export function useCreateEmployee() {
  return _useCreateEmployee(useRestClient());
}

export function useUpdateEmployee() {
  return _useUpdateEmployee(useRestClient());
}

export function useDeleteEmployee() {
  return _useDeleteEmployee(useRestClient());
}

export function useEmployeeCalendar(id: number) {
  return _useEmployeeCalendar(useRestClient(), id);
}

export function useCalendarAction(id: number) {
  return _useCalendarAction(useRestClient(), id);
}

export function useLinkableAccounts(search: string, enabled: boolean) {
  return _useLinkableAccounts(useRestClient(), search, enabled);
}

export function useLinkEmployeeAccount() {
  return _useLinkEmployeeAccount(useRestClient());
}

export function useUnlinkEmployeeAccount() {
  return _useUnlinkEmployeeAccount(useRestClient());
}
