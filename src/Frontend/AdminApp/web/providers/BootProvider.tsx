// src/Frontend/AdminApp/web/providers/BootProvider.tsx
import { setSiteTimeFormat } from '@core/time/siteClock';
import React, { createContext, useCallback, useContext, useState } from 'react';
import type { BootPayload } from '@core/types/boot-payload';

/** A shallow patch of the boot branches that settings and the profile can change. */
export interface BootPatch {
  settingsSummary?: Partial<BootPayload['settingsSummary']>;
  env?: Partial<BootPayload['env']>;
  currentUser?: Partial<BootPayload['viewer']['currentUser']>;
}

type UpdateBoot = (patch: BootPatch) => void;

const BootContext = createContext<BootPayload | null>(null);
const noop: UpdateBoot = () => {};
const UpdateBootContext = createContext<UpdateBoot>(noop);

/**
 * Holds the boot payload in state, so a saved setting (currency, formats, time
 * zone) reaches every screen without a reload. A new `payload` prop replaces
 * the state (fresh boot).
 */
export function BootProvider({ payload, children }: { payload: BootPayload; children: React.ReactNode }) {
  const [source, setSource] = useState(payload);
  const [current, setCurrent] = useState(payload);
  if (source !== payload) {
    setSource(payload);
    setCurrent(payload);
  }

  // Before the children draw their times.
  setSiteTimeFormat((source !== payload ? payload : current).settingsSummary?.timeFormat);

  const update = useCallback<UpdateBoot>((patch) => {
    setCurrent((prev) => ({
      ...prev,
      settingsSummary: patch.settingsSummary
        ? { ...prev.settingsSummary, ...patch.settingsSummary }
        : prev.settingsSummary,
      env: patch.env ? { ...prev.env, ...patch.env } : prev.env,
      viewer: patch.currentUser
        ? { ...prev.viewer, currentUser: { ...prev.viewer.currentUser, ...patch.currentUser } }
        : prev.viewer,
    }));
  }, []);

  return (
    <UpdateBootContext.Provider value={update}>
      <BootContext.Provider value={source !== payload ? payload : current}>{children}</BootContext.Provider>
    </UpdateBootContext.Provider>
  );
}

export function useBootPayload(): BootPayload {
  const ctx = useContext(BootContext);
  if (!ctx) throw new Error('useBootPayload must be used within BootProvider');
  return ctx;
}

/**
 * Non-throwing variant — returns null when rendered outside a BootProvider.
 * Used by leaf presentational components (e.g. MoneyDisplay) that should degrade
 * gracefully in isolation (tests, storybook) rather than crash.
 */
export function useOptionalBootPayload(): BootPayload | null {
  return useContext(BootContext);
}

/** Patches settingsSummary / env of the live boot payload; a no-op outside a BootProvider. */
export function useUpdateBoot(): UpdateBoot {
  return useContext(UpdateBootContext);
}
