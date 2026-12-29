// src/Frontend/AdminApp/web/capabilities/useCan.ts
import { useBootPayload } from '@web/providers/BootProvider';

export function useCan(capability: string): boolean {
  const boot = useBootPayload();
  return Boolean(boot.viewer.capabilities[capability]);
}
