// src/Frontend/AdminApp/web/providers/AssetsUrlProvider.tsx
import React, { createContext, useContext } from 'react';

const AssetsUrlContext = createContext<string | null>(null);

/** The address of the plugin's `assets/` folder, for pictures loaded on demand. */
export function AssetsUrlProvider({ url, children }: { url: string; children: React.ReactNode }) {
  return <AssetsUrlContext.Provider value={url}>{children}</AssetsUrlContext.Provider>;
}

/** Full address of a file under `assets/`; null outside the app (standalone tests). */
export function useAssetUrl(path: string): string | null {
  const base = useContext(AssetsUrlContext);
  return base ? `${base.replace(/\/?$/, '/')}${path}` : null;
}
