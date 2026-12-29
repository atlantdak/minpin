// "Send a test email": one email with the unsaved changes and the sample
// booking, to one address. Saves nothing.
import * as React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingsValues } from '@core/schemas/settings.schema';
import { emailToolError, useSendTestEmail } from '@core/queries/useEmailTools';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { IconAlertCircle, IconSend } from '@web/components/ui/Icons';
import { FieldError } from '../../fields/FieldShell';
import { emailAddressError } from '../../lib/validateField';

export interface SendTestDialogProps {
  /** Kept mounted while closed: the dialog returns the focus on closing. */
  open: boolean;
  email: EmailCatalogItem;
  /** The changed settings, checked by the caller. */
  values: SettingsValues;
  defaultAddress: string;
  onClose: () => void;
}

const FORM = 'em-test-form';
const INPUT = 'em-test-to';

function waitText(seconds: number): string {
  const minutes = Math.ceil(seconds / 60);
  const hours = Math.ceil(minutes / 60);
  return minutes < 90
    ? /* translators: %d: number of minutes. */
      sprintf(_n('Try again in %d minute.', 'Try again in %d minutes.', minutes, 'minpin'), minutes)
    : /* translators: %d: number of hours. */
      sprintf(_n('Try again in %d hour.', 'Try again in %d hours.', hours, 'minpin'), hours);
}

function failureText(error: unknown): string {
  const failure = emailToolError(error);
  if (failure.kind === 'rate_limited') {
    return `${__('You’ve sent several test emails.', 'minpin')} ${waitText(failure.retryAfter)}`;
  }
  return failure.kind === 'invalid' ? [failure.message, ...Object.values(failure.fieldErrors)].join(' ') : failure.message;
}

export function SendTestDialog({ open, email, values, defaultAddress, onClose }: SendTestDialogProps) {
  const { addNotice } = useAppNotices();
  const { mutateAsync } = useSendTestEmail(useRestClient());
  const input = React.useRef<HTMLInputElement>(null);
  const [to, setTo] = React.useState(defaultAddress);
  const [addressError, setAddressError] = React.useState<string | null>(null);
  const [failure, setFailure] = React.useState<string | null>(null);
  const [sending, setSending] = React.useState(false);

  React.useLayoutEffect(() => {
    if (!open) return;
    setTo(defaultAddress);
    setAddressError(null);
    setFailure(null);
    setSending(false);
    // Only on opening: a later change of the draft must not replace what was typed.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  // The button is disabled while sending and loses the focus; give it back.
  React.useEffect(() => {
    if (failure) input.current?.focus();
  }, [failure]);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (sending) return;
    const address = to.trim();
    if (address === '' || emailAddressError(address)) {
      setAddressError(__('Enter an email address, like you@example.com.', 'minpin'));
      input.current?.focus();
      return;
    }
    setFailure(null);
    setSending(true);
    try {
      const result = await mutateAsync({ email: email.key, to: address, values });
      onClose();
      /* translators: %s: an email address. */
      addNotice({ status: 'success', content: sprintf(__('Test email sent to %s.', 'minpin'), result.to) });
    } catch (error) {
      setSending(false);
      setFailure(failureText(error));
    }
  };

  return (
    <Dialog
      open={open}
      size="sm"
      onClose={() => {
        if (!sending) onClose();
      }}
      initialFocusRef={input}
      title={__('Send a test email', 'minpin')}
      description={sprintf(
        /* translators: %s: the name of an email, e.g. "Booking confirmed". */
        __('“%s” with a sample booking, including changes you haven’t saved. The subject starts with [Test].', 'minpin'),
        email.label,
      )}
      footer={
        <>
          <Button variant="outline" size="sm" disabled={sending} onClick={onClose}>
            {__('Cancel', 'minpin')}
          </Button>
          <Button type="submit" form={FORM} size="sm" loading={sending}>
            {sending ? null : <IconSend size={16} />}
            {sending ? __('Sending…', 'minpin') : __('Send test', 'minpin')}
          </Button>
        </>
      }
    >
      <form id={FORM} className="field set-field" noValidate onSubmit={(event) => void submit(event)}>
        <label className="field__label set-field__label" htmlFor={INPUT}>
          {__('Send to', 'minpin')}
        </label>
        <input
          ref={input}
          id={INPUT}
          type="email"
          autoComplete="email"
          className={addressError ? 'bk-input bk-input--error' : 'bk-input'}
          value={to}
          readOnly={sending}
          aria-required="true"
          aria-invalid={addressError ? 'true' : undefined}
          aria-describedby={addressError ? `${INPUT}-error` : undefined}
          onChange={(e) => {
            setTo((e.target as HTMLInputElement).value);
            setAddressError(null);
          }}
        />
        {addressError ? <FieldError id={`${INPUT}-error`} message={addressError} /> : null}
        {failure ? (
          <p className="set-note set-note--error" role="alert">
            <IconAlertCircle size={16} />
            <span>{failure}</span>
          </p>
        ) : null}
      </form>
    </Dialog>
  );
}
