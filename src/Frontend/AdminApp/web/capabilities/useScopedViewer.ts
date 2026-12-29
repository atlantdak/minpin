// src/Frontend/AdminApp/web/capabilities/useScopedViewer.ts
import { useBootPayload } from '@web/providers/BootProvider';

/**
 * True when the server applies a restricted booking scope to the viewer (capability
 * spec D2/D3; CurrentUserBookingScope): an Appointment Employee sees and edits only
 * their own employee record and schedule, and may not create, delete or re-status
 * employees.
 *
 * The answer is the server's (boot `viewer.scoped`): two roles at once, or a multisite
 * super admin, cannot be told apart from the capability map. A missing flag reads as scoped.
 */
export function useIsScopedViewer(): boolean {
  return useBootPayload().viewer.scoped !== false;
}
