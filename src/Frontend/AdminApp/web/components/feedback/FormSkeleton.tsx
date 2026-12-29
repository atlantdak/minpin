// src/Frontend/AdminApp/web/components/feedback/FormSkeleton.tsx
import React from 'react';
import { Sk, Skeleton } from './Skeleton';

function Section({ fields, tall = false }: { fields: number; tall?: boolean }) {
  return (
    <div className="form-section">
      <div className="form-section__hd"><Sk w={140} h={20} /></div>
      <div className="form-section__bd">
        {Array.from({ length: fields }, (_, i) => (
          <div key={i} className={`field${tall && i < 2 ? ' field--full' : ''}`}>
            <Sk w="35%" h={12} />
            <Sk h={tall && i === 1 ? 88 : 'var(--ctl-md)'} />
          </div>
        ))}
      </div>
    </div>
  );
}

/** A form that is loading. `aside` — the form has a second, narrower column. */
export function FormSkeleton({ aside = false }: { aside?: boolean }) {
  if (!aside) {
    return <Skeleton><Section fields={4} /><Section fields={2} /></Skeleton>;
  }
  return (
    <Skeleton className="cat-form">
      <div className="cat-form__col"><Section fields={4} tall /><Section fields={2} /></div>
      <aside className="cat-form__col"><Section fields={2} /></aside>
    </Skeleton>
  );
}
