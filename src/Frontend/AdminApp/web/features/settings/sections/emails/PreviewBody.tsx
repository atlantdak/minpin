// The inside of a preview card: the email as a line of an inbox and the email
// itself, with a note when it could not be brought up to date.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalogItem } from '@core/schemas/emails.schema';
import type { EmailPreviewState } from '@core/queries/useEmailTools';
import { IconAlertTriangle } from '@web/components/ui/Icons';
import { InboxLine, type Sender } from './InboxLine';
import { PreviewFrame, type PreviewDevice } from './PreviewFrame';

export interface PreviewBodyProps {
  email: EmailCatalogItem;
  sender: Sender;
  state: EmailPreviewState;
  device: PreviewDevice;
  /** The frame around the email is dark too. */
  dark?: boolean;
  /** Last touch to the picture, e.g. the mark of the chosen block. */
  decorate?: (html: string) => string;
  /** Notes between the inbox line and the email. */
  children?: React.ReactNode;
}

export function PreviewBody({ email, sender, state, device, dark = false, decorate, children }: PreviewBodyProps) {
  const { preview, isUpdating, error, refetch } = state;
  const stage = ['em-stage', `em-stage--${device}`, isUpdating ? 'is-updating' : '', dark ? 'em-stage--dark' : ''];
  return (
    <>
      {email.channel === 'email' ? (
        <div className="em-preview__mail">
          <InboxLine sender={sender} preview={preview} failed={Boolean(error)} />
        </div>
      ) : null}
      <div role="status">
        {error ? (
          <div className="set-note set-note--warn em-fix em-preview__error">
            <IconAlertTriangle size={16} />
            <span>
              {__('The preview could not be updated.', 'minpin')} {error instanceof Error ? error.message : null}
            </span>
            <button type="button" className="set-linkb" onClick={refetch}>
              {__('Try again', 'minpin')}
            </button>
          </div>
        ) : null}
      </div>
      {children}
      <div className={stage.filter(Boolean).join(' ')} aria-busy={isUpdating}>
        {preview ? (
          <PreviewFrame
            html={decorate ? decorate(preview.html) : preview.html}
            device={device}
            /* translators: %s: the name of an email, e.g. "Booking confirmed". */
            title={sprintf(__('Preview of “%s”', 'minpin'), email.label)}
          />
        ) : (
          <div className={`em-frame em-frame--${device}${error ? '' : ' sk-block'}`} />
        )}
      </div>
    </>
  );
}
