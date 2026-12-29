import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { useRestClient } from '@web/providers/RestClientProvider';
import { EMPLOYEE_LOCATIONS_KEY } from '@/features/bookings/employee-locations';
import type { ScheduleEntry } from './schedule-schema';

const SCHEDULE_KEY = 'schedules';
const SCHEDULE_ENDPOINT = '/schedules';

export function useSchedule(employeeId: number | null) {
  const client = useRestClient();
  return useQuery({
    queryKey: [SCHEDULE_KEY, employeeId],
    queryFn: () =>
      client.get<ScheduleEntry[]>(
        `${SCHEDULE_ENDPOINT}?employee_id=${employeeId}`,
      ),
    enabled: employeeId != null && employeeId > 0,
  });
}

export function useSaveSchedule() {
  const client = useRestClient();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      employeeId,
      entries,
    }: {
      employeeId: number;
      entries: Array<{
        day_of_week: number;
        location_id: number | null;
        start_time: string | null;
        end_time: string | null;
        type: string;
      }>;
    }) =>
      client.post<ScheduleEntry[]>(SCHEDULE_ENDPOINT, {
        employee_id: employeeId,
        entries,
      }),
    onSuccess: (_data, variables) => {
      queryClient.invalidateQueries({
        queryKey: [SCHEDULE_KEY, variables.employeeId],
      });
      // Booking pickers narrow employee↔location by schedule rows.
      queryClient.invalidateQueries({ queryKey: [EMPLOYEE_LOCATIONS_KEY] });
      // A colleague left without a shift here is no longer among a branch manager's employees.
      if (variables.entries.length === 0) queryClient.invalidateQueries({ queryKey: ['employees'] });
    },
  });
}

interface EmployeeOption {
  id: number;
  name: string;
  avatar_url?: string | null;
  status?: string;
  /** Sent to a scoped viewer on their own record only. */
  wp_user_id?: number | null;
}

/**
 * @param ownOnly a scoped viewer: the edit context returns only their own linked record, and for a
 *        branch manager the people of their locations (EmployeesController::get_items) — the view context would list every colleague,
 *        whose schedules are a 403 for them.
 */
export function useEmployeesForPicker(ownOnly = false) {
  const client = useRestClient();
  return useQuery({
    queryKey: ['employees', 'picker', ownOnly ? 'own' : 'all'],
    queryFn: () =>
      client.get<EmployeeOption[]>(`/employees?per_page=100&status=published,draft${ownOnly ? '&context=edit' : ''}`),
  });
}

export interface LocationOption {
  id: number;
  name: string;
}

export function useLocationsForPicker() {
  const client = useRestClient();
  return useQuery({
    queryKey: ['locations', 'picker'],
    queryFn: () =>
      client.get<LocationOption[]>('/locations?per_page=100'),
  });
}
