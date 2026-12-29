// src/Frontend/AdminApp/web/shell/ShellProvider.tsx
import React, { createContext, useContext, useReducer } from 'react';

interface ShellState {
  activeModal: string | null;
  activeDrawer: string | null;
}

type ShellAction =
  | { type: 'openModal'; id: string }
  | { type: 'closeModal' }
  | { type: 'openDrawer'; id: string }
  | { type: 'closeDrawer' };

function reducer(state: ShellState, action: ShellAction): ShellState {
  switch (action.type) {
    case 'openModal':   return { ...state, activeModal: action.id };
    case 'closeModal':  return { ...state, activeModal: null };
    case 'openDrawer':  return { ...state, activeDrawer: action.id };
    case 'closeDrawer': return { ...state, activeDrawer: null };
  }
}

interface ShellContextValue extends ShellState {
  openModal(id: string): void;
  closeModal(): void;
  openDrawer(id: string): void;
  closeDrawer(): void;
}

const ShellContext = createContext<ShellContextValue | null>(null);

export function ShellProvider({ children }: { children: React.ReactNode }) {
  const [state, dispatch] = useReducer(reducer, {
    activeModal: null, activeDrawer: null,
  });

  const value: ShellContextValue = {
    ...state,
    openModal: (id) => dispatch({ type: 'openModal', id }),
    closeModal: () => dispatch({ type: 'closeModal' }),
    openDrawer: (id) => dispatch({ type: 'openDrawer', id }),
    closeDrawer: () => dispatch({ type: 'closeDrawer' }),
  };

  return <ShellContext.Provider value={value}>{children}</ShellContext.Provider>;
}

export function useShell(): ShellContextValue {
  const ctx = useContext(ShellContext);
  if (!ctx) throw new Error('useShell must be used within ShellProvider');
  return ctx;
}
