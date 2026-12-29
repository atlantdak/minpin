// "Emails" of a booking: what will go out, what went out, and the confirmation once more.
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { SentBookingEmail } from '@core/schemas/bookingEmails.schema';
import { useBookingEmails, useResendConfirmation } from '@/features/bookings/useBookingEmails';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { Badge } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { IconSend } from '@web/components/ui/Icons';
import { formatTimelineWhen } from './StatusTimeline';

interface Props {
  bookingId: number;
  titleId: string;
  siteTimeZone: string;
  locale: string;
  canResend: boolean;
}

function audienceLabel(audience: SentBookingEmail['audience']): string {
  switch (audience) {
    case 'customer': return __('To the customer', 'minpin');
    case 'employee': return __('To the employee', 'minpin');
    case 'admin': return __('To you', 'minpin');
    case 'copy': return __('Copy to a teammate', 'minpin');
    case 'address': return __('To other addresses', 'minpin');
  }
}

export function BookingEmailsCard({ bookingId, titleId, siteTimeZone, locale, canResend }: Props) {
  const { data, isError, refetch } = useBookingEmails(bookingId);
  const resend = useResendConfirmation(bookingId);
  const { addNotice } = useAppNotices();
  const when = (at: string) => formatTimelineWhen(at, siteTimeZone, locale);

  async function send() {
    try {
      await resend.mutateAsync();
      addNotice({ status: 'success', content: __('Email sent to the customer.', 'minpin') });
    } catch (e) {
      addNotice({ status: 'error', content: (e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin') });
    }
  }

  return (
    <section className="detail-card" aria-labelledby={titleId} data-testid="booking-emails">
      <div className="detail-card__hd">
        <h2 id={titleId} className="detail-card__title">{__('Emails', 'minpin')}</h2>
      </div>
      <div className="detail-card__bd bk-emails">
        {isError && (
          <p className="detail-notes">
            {__('Could not be loaded', 'minpin')}{' '}
            <Button variant="outline" size="sm" onClick={() => void refetch()}>{__('Retry', 'minpin')}</Button>
          </p>
        )}
        {data && data.planned.length + data.sent.length === 0 && (
          <p className="detail-notes">{__('No emails yet.', 'minpin')}</p>
        )}
        {data && data.planned.length + data.sent.length > 0 && (
          <ul className="bk-emails__list">
            {data.planned.map(({ email, label, at_gmt }) => (
              <li key={`${email}-${at_gmt}`}>
                <span className="bk-emails__what">
                  {label}
                  <Badge tone="info">{__('Planned', 'minpin')}</Badge>
                </span>
                <span className="bk-emails__meta">
                  {/* translators: %s: date and time. */}
                  {sprintf(__('Will go out %s', 'minpin'), when(at_gmt))}
                </span>
              </li>
            ))}
            {data.sent.map(({ email, label, audience, sent, at_gmt }, i) => (
              <li key={`${email}-${i}`}>
                <span className="bk-emails__what">
                  {label}
                  {!sent && <Badge tone="error">{__('Not sent', 'minpin')}</Badge>}
                </span>
                <span className="bk-emails__meta">
                  {audienceLabel(audience)} · <time dateTime={at_gmt}>{when(at_gmt)}</time>
                </span>
              </li>
            ))}
          </ul>
        )}
        {canResend && data?.confirmation && (
          <div className="bk-emails__do">
            <Button variant="outline" loading={resend.isPending} disabled={resend.isPending} onClick={() => void send()}>
              <IconSend size={16} />
              {__('Send the confirmation again', 'minpin')}
            </Button>
            {/* translators: %s: the name of an email, e.g. "Booking confirmed". */}
            <span className="bk-emails__meta">{sprintf(__('The customer gets “%s”.', 'minpin'), data.confirmation.label)}</span>
          </div>
        )}
      </div>
    </section>
  );
}
