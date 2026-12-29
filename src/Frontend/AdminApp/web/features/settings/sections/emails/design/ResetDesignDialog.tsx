import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';

export interface ResetDesignDialogProps {
  /** Kept mounted while closed: the dialog returns the focus on closing. */
  open: boolean;
  onReset: () => void;
  onClose: () => void;
}

export function ResetDesignDialog({ open, onReset, onClose }: ResetDesignDialogProps) {
  return (
    <Dialog
      open={open}
      size="sm"
      onClose={onClose}
      title={__('Reset the email design?', 'minpin')}
      description={__('Colors, fonts, blocks and the footer go back to the standard look, “Calm”. Your logo and the words of each email stay as they are.', 'minpin')}
      footer={
        <>
          <Button variant="outline" size="sm" onClick={onClose}>
            {__('Cancel', 'minpin')}
          </Button>
          <Button size="sm" onClick={onReset}>
            {__('Reset', 'minpin')}
          </Button>
        </>
      }
    />
  );
}
