import React from 'react';
import { _n, sprintf } from '@wordpress/i18n';

/** "3 more": opens the day the visits did not fit into. */
export function MoreVisits({ count, onOpen }: { count: number; onOpen: () => void }) {
  if (count <= 0) return null;
  return (
    <button type="button" className="cal-more" onClick={onOpen}>
      {sprintf(_n('%d more', '%d more', count, 'minpin'), count)}
    </button>
  );
}
