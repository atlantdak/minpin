// SaveState.tsx — what the bar under a form says about it.
import React from 'react';
import { __ } from '@wordpress/i18n';

/** A record that does not exist yet is never "saved", even while its form is untouched. */
export function SaveState({ dirty, isNew = false }: { dirty: boolean; isNew?: boolean }) {
  if (dirty) return <strong>{__('Unsaved changes', 'minpin')}</strong>;
  return <>{isNew ? __('Not saved yet', 'minpin') : __('All changes saved', 'minpin')}</>;
}
