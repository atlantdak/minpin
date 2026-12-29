// src/Frontend/AdminApp/web/components/feedback/LoadError.tsx
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { IconServer } from '@web/components/ui/Icons';
import { EmptyState } from './EmptyState';

/**
 * What the thrown error tells about the failure: "HTTP <status> · <code>" and the message
 * (ApiError from core/api/restClient), or just the message (a network TypeError). Null when
 * there is nothing to show — the disclosure is then left out.
 */
function errorDetails(error: unknown): string | null {
  if (error === null || typeof error !== 'object') return null;
  const { status, code, message } = error as { status?: unknown; code?: unknown; message?: unknown };
  const head = [
    typeof status === 'number' && status > 0 ? sprintf(__('HTTP %d', 'minpin'), status) : '',
    typeof code === 'string' ? code.trim() : '',
  ]
    .filter(Boolean)
    .join(' · ');
  const text = typeof message === 'string' ? message.trim() : '';
  const lines = [head, text !== code ? text : ''].filter(Boolean);
  return lines.length > 0 ? lines.join('\n') : null;
}

export interface LoadErrorProps {
  title?: string;
  error?: unknown;
  onRetry?: () => void;
  isRetrying?: boolean;
}

/** A page or list whose data did not arrive. Never shown as "nothing here yet": the data is still on the site. */
export function LoadError({ title, error, onRetry, isRetrying }: LoadErrorProps) {
  const details = errorDetails(error);
  return (
    <EmptyState
      icon={IconServer}
      tone="warning"
      title={title ?? __('The data didn’t load', 'minpin')}
      description={__('The site didn’t answer this request. Nothing was changed — try again in a moment.', 'minpin')}
      actions={onRetry ? [{ label: __('Try again', 'minpin'), onClick: onRetry, variant: 'outline', disabled: isRetrying }] : []}
    >
      {details !== null && (
        <details className="state__details">
          <summary>{__('Technical details', 'minpin')}</summary>
          <pre>{details}</pre>
        </details>
      )}
    </EmptyState>
  );
}
