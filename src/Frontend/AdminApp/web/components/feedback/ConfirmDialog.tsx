import React from 'react';
import { __ } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { IconAlertTriangle } from '@web/components/ui/Icons';

interface Props {
  isOpen: boolean;
  title: string;
  message: React.ReactNode;
  confirmLabel?: string;
  cancelLabel?: string;
  destructive?: boolean;
  /**
   * Warning strip shown above the message of a destructive dialog. Defaults to
   * "This action cannot be undone."; pass null when the step can be reversed
   * (e.g. a cancelled booking can be restored), so the dialog doesn't overstate it.
   */
  warning?: string | null;
  onConfirm: () => void;
  onCancel: () => void;
}

export function ConfirmDialog({
  isOpen, title, message,
  confirmLabel = __('Confirm', 'minpin'), cancelLabel = __('Cancel', 'minpin'),
  destructive, warning = __('This action cannot be undone.', 'minpin'), onConfirm, onCancel,
}: Props) {
  return (
    <Dialog
      open={isOpen}
      onClose={onCancel}
      title={title}
      size="sm"
      footer={
        <>
          <button className="btn" onClick={onCancel}>{cancelLabel}</button>
          <button
            className={`btn btn--${destructive ? 'danger' : 'primary'}`}
            onClick={onConfirm}
          >{confirmLabel}</button>
        </>
      }
    >
      {destructive && warning !== null && (
        <div className="confirm-dialog__warning">
          <IconAlertTriangle size={16} color="var(--warning)" />
          <span>{warning}</span>
        </div>
      )}
      <div className="confirm-dialog__body">{message}</div>
    </Dialog>
  );
}
