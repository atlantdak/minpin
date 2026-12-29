// src/Frontend/AdminApp/web/shell/TopBarCrumbsSlot.tsx
//
// The page's breadcrumb trail is shown in the top bar (.app-tb__left), not
// inside the page. Pages render <TopBarCrumbs> where the trail belongs in
// their own tree; the shell's provider portals it into the bar's outlet.
import React, { createContext, useContext, useState } from 'react';
import { createPortal } from 'react-dom';

// `undefined` = no provider at all (standalone component tests: render
// inline); `null` = provider present but the outlet is not mounted yet.
const OutletContext = createContext<HTMLElement | null | undefined>(undefined);
const SetterContext = createContext<(el: HTMLElement | null) => void>(() => {});

export function TopBarCrumbsProvider({ children }: { children: React.ReactNode }) {
  const [el, setEl] = useState<HTMLElement | null>(null);
  return (
    <OutletContext.Provider value={el}>
      <SetterContext.Provider value={setEl}>{children}</SetterContext.Provider>
    </OutletContext.Provider>
  );
}

/** Ref setter for the element that receives the trail (used by AppTopBar). */
export function useTopBarCrumbsOutlet(): (el: HTMLElement | null) => void {
  return useContext(SetterContext);
}

export function TopBarCrumbs({ children }: { children: React.ReactNode }) {
  const el = useContext(OutletContext);
  if (el === undefined) return <>{children}</>;
  // The outlet is set from a ref callback, so this re-renders before paint;
  // returning null meanwhile keeps the trail from flashing inside the page.
  if (el === null) return null;
  return createPortal(children, el);
}
