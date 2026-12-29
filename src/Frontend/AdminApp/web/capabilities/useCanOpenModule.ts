import { useBootPayload } from '@web/providers/BootProvider';

/**
 * The capability half of ModuleRouter's own check, so a link shows exactly when the screen
 * behind it opens. An entry without a capability is open to everyone who sees the admin app.
 */
export function mayOpen(capability: string | undefined, capabilities: Record<string, boolean>): boolean {
  return !capability || Boolean(capabilities[capability]);
}

/** `canOpen('bookings')` — is the module registered, and does the viewer hold its capability? */
export function useCanOpenModule(): (moduleId: string) => boolean {
  const boot = useBootPayload();
  return (moduleId) => {
    const entry = boot.routing.routeRegistry[moduleId];
    return entry !== undefined && mayOpen(entry.capability, boot.viewer.capabilities);
  };
}
