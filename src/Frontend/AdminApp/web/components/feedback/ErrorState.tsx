// src/Frontend/AdminApp/web/components/feedback/ErrorState.tsx
import React from 'react';
import { __ } from '@wordpress/i18n';
import { Mascot } from '@web/components/ui/Mascot';

/** What browsers say, in English, when a request got no answer at all. */
const NO_ANSWER = /^(Failed to fetch|Load failed|NetworkError)/i;

interface Props {
  title: string;
  message?: string;
  onRetry?: () => void;
}

export function ErrorState({ title, message, onRetry }: Props) {
  const text = message && NO_ANSWER.test(message)
    ? __('The site didn’t answer this request. Nothing was changed — try again in a moment.', 'minpin')
    : message;
  return (
    <div className="state state--think" role="alert">
      <Mascot pose="think" />
      <div className="state__title">{title}</div>
      {text && <div className="state__desc">{text}</div>}
      {onRetry && (
        <div className="state__actions">
          <button type="button" className="btn btn--outline" onClick={onRetry}>{__('Try again', 'minpin')}</button>
        </div>
      )}
    </div>
  );
}
