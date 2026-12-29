// The Google calendar of an employee: minpin/v1/google-calendar/employees/{id}.
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';

export interface EmployeeCalendar {
  /** The keys of the app in Google Cloud are entered. */
  ready: boolean;
  connected: boolean;
  email: string;
  read_busy: boolean;
  status: string;
  tone: 'success' | 'warning' | 'error' | 'info' | 'neutral';
  /** About the busy time; empty when all is well. */
  note: string;
  /** Only connecting again helps. */
  reconnect: boolean;
  can_retry: boolean;
  /** Empty for a viewer who may not open the settings of Google Calendar. */
  settings_url: string;
}

export interface CalendarAction {
  action: 'connect' | 'disconnect' | 'busy' | 'retry';
  body?: Record<string, boolean>;
}

/** Either the page of Google to go to or what to say. */
export interface CalendarAnswer {
  url?: string;
  message?: string;
}

const key = (id: number) => ['employee-calendar', id];
const path = (id: number) => `/google-calendar/employees/${id}`;

export function useEmployeeCalendar(client: RestClient, id: number) {
  return useQuery<EmployeeCalendar>({
    queryKey: key(id),
    queryFn: () => client.get<EmployeeCalendar>(path(id)),
    // While the queue works, the state changes without the viewer.
    refetchInterval: ({ state }) => (state.data?.tone === 'info' ? 5000 : false),
  });
}

export function useCalendarAction(client: RestClient, id: number) {
  const qc = useQueryClient();
  return useMutation<CalendarAnswer, Error, CalendarAction>({
    mutationFn: ({ action, body }) => client.post<CalendarAnswer>(`${path(id)}/${action}`, body ?? {}),
    onSuccess: () => qc.invalidateQueries({ queryKey: key(id) }),
  });
}
