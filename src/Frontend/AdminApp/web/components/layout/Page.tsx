// src/Frontend/AdminApp/web/components/layout/Page.tsx
import React from 'react';
import { PageHeader, type PageHeaderProps } from './PageHeader';

type Props = PageHeaderProps & { children: React.ReactNode };

export function Page(props: Props) {
  const { children, ...headerProps } = props;
  return (
    <div className="page">
      <PageHeader {...headerProps} />
      {children}
    </div>
  );
}
