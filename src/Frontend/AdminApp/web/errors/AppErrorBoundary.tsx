// src/Frontend/AdminApp/web/errors/AppErrorBoundary.tsx
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';

interface State { hasError: boolean; error: Error | null; }

export class AppErrorBoundary extends React.Component<
  { children: React.ReactNode },
  State
> {
  state: State = { hasError: false, error: null };

  static getDerivedStateFromError(error: Error): State {
    return { hasError: true, error };
  }

  componentDidCatch(error: Error, info: React.ErrorInfo) {
    console.error('MinPin SPA crashed:', error, info);
  }

  render() {
    if (this.state.hasError) {
      return (
        <div className="state state--crash">
          <h2>{__('Something went wrong', 'minpin')}</h2>
          <p>{sprintf(/* translators: %s: name of the product. */ __('The %s admin app crashed. Please reload the page.', 'minpin'), brand().name)}</p>
          <pre>{this.state.error?.message}</pre>
        </div>
      );
    }
    return this.props.children;
  }
}
