// src/Frontend/AdminApp/web/shell/PageFooterSlot.tsx
import React, { createContext, useContext, useState } from 'react';
import { createPortal } from 'react-dom';

const OutletContext = createContext<HTMLElement | null>(null);
const SetterContext = createContext<(el: HTMLElement | null) => void>(() => {});

export function PageFooterProvider({ children }: { children: React.ReactNode }) {
  const [el, setEl] = useState<HTMLElement | null>(null);
  return (
    <OutletContext.Provider value={el}>
      <SetterContext.Provider value={setEl}>{children}</SetterContext.Provider>
    </OutletContext.Provider>
  );
}

export function PageFooterOutlet() {
  const setEl = useContext(SetterContext);
  return <div className="app-main__footer" ref={setEl} />;
}

export function PageFooter({ children }: { children: React.ReactNode }) {
  const el = useContext(OutletContext);
  // Fallback: render inline when there is no outlet (standalone component tests).
  return el ? createPortal(children, el) : <>{children}</>;
}
