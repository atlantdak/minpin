// src/Frontend/AdminApp/web/components/patterns/EntityDetailShell.tsx
import React from 'react';

interface Props {
  main: React.ReactNode;
  aside?: React.ReactNode;
}

export function EntityDetailShell({ main, aside }: Props) {
  return (
    <div className="eds">
      <div className="eds__main">{main}</div>
      {aside && <aside className="eds__aside">{aside}</aside>}
    </div>
  );
}
