// "Save your changes to Booking?" — asked when the owner leaves a settings
// section with unsaved changes (useLeaveGuard). Names the changes by their
// short names ("Confirmation, Time slot step"), not the long field labels.
import * as React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { SettingField } from '@core/schemas/settings.schema';
import { Dialog } from '@web/components/overlay/Dialog';
import { IconAlertTriangle } from '@web/components/ui/Icons';
import { shortLabel } from './lib/shortLabels';

export interface LeaveDialogProps {
  open: boolean;
  /** Name of the section with the changes ("Booking"). */
  groupLabel: string;
  /** Its changed keys. */
  changed: string[];
  fields: Record<string, SettingField>;
  onStay: () => void;
  onDiscard: () => void;
  onSave: () => void;
}

export function LeaveDialog({ open, groupLabel, changed, fields, onStay, onDiscard, onSave }: LeaveDialogProps) {
  const count = changed.length;
  const names = changed.map((key) => shortLabel(key, fields)).join(', ');
  return (
    <Dialog
      open={open}
      onClose={onStay}
      size="sm"
      icon={<IconAlertTriangle size={18} />}
      tone="warning"
      showClose={false}
      /* translators: %s: the name of a settings section, e.g. "Booking". */
      title={sprintf(__('Save your changes to %s?', 'minpin'), groupLabel)}
      description={sprintf(
        /* translators: 1: how many settings changed, 2: their short names, comma-separated. */
        _n(
          'You changed %1$d setting here: %2$s. It is not saved yet.',
          'You changed %1$d settings here: %2$s. They are not saved yet.',
          count,
          'minpin',
        ),
        count,
        names,
      )}
      footer={
        <>
          <button type="button" className="btn btn--outline" onClick={onStay}>
            {__('Stay here', 'minpin')}
          </button>
          <button type="button" className="btn btn--outline" onClick={onDiscard}>
            {__('Discard changes', 'minpin')}
          </button>
          <button type="button" className="btn btn--primary" onClick={onSave}>
            {__('Save and continue', 'minpin')}
          </button>
        </>
      }
    />
  );
}
