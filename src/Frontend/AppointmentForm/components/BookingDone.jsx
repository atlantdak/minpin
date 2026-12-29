import { useEffect, useRef, useState } from 'preact/hooks';
import { __, sprintf } from '../core/i18n.js';
import { calendarFile, googleLink, yahooLink } from '../core/calendar-links.js';
import { formatPrice, priceLabel } from '../core/price-calculator.js';
import { whenOf } from './cart/CartItem.jsx';
import { Icon } from './ui/Icon.jsx';
import { Button } from './ui/Button.jsx';
import appStyles from '../styles/appointment-form.module.css';
import styles from '../styles/booking-done.module.css';

/** @param {{visits: import('../core/calendar-links.js').Visit[], uid: string}} props */
function AddToCalendar({ visits, uid }) {
  const [file, setFile] = useState('');
  useEffect(() => {
    const url = URL.createObjectURL(new Blob([calendarFile(visits, uid)], { type: 'text/calendar' }));
    setFile(url);
    return () => URL.revokeObjectURL(url);
  }, [uid, visits.length]);

  return (
    <section class={styles.calendar}>
      <h3 class={styles.calendarTitle}>{__('Add to calendar', 'minpin')}</h3>
      {visits.map((visit, i) => (
        <div key={i} class={styles.links}>
          {visits.length > 1 && <span class={styles.linksName}>{visit.title}</span>}
          <a class={styles.link} href={googleLink(visit)} target="_blank" rel="noopener noreferrer">Google</a>
          <a class={styles.link} href={yahooLink(visit)} target="_blank" rel="noopener noreferrer">Yahoo</a>
          {visits.length === 1 && <a class={styles.link} href={file} download="booking.ics">Apple, Outlook</a>}
        </div>
      ))}
      {visits.length > 1 && <div class={styles.links}><a class={styles.link} href={file} download="booking.ics">Apple, Outlook</a></div>}
    </section>
  );
}

/**
 * The booking is made: what was booked, links to calendars and the way to one more booking.
 *
 * @param {{
 *   booking: object|null,
 *   visits: Array<import('../core/calendar-links.js').Visit & {date: string, time: string, details: string[]}>,
 *   email: string, asksAccount?: boolean, settings: object, onAgain: () => void,
 * }} props
 */
export function BookingDone({ booking, visits, email, asksAccount = false, settings, onAgain }) {
  // The button that was pressed is gone: the keyboard and the screen reader go on from here.
  const top = useRef(null);
  useEffect(() => { top.current?.focus(); }, []);

  const waits = booking?.status === 'pending' || booking?.status === 'on-hold';
  const total = booking?.totals?.total;
  // The owner may have switched the email off.
  const writes = booking?.sends_email !== false;
  const sent = () => sprintf(/* translators: %s: email address. */ __('A confirmation has been sent to %s', 'minpin'), email || __('your email', 'minpin'));
  const awaiting = () => (writes ? __('Your booking is awaiting confirmation. We’ll email you once it’s approved.', 'minpin') : __('Your booking is awaiting confirmation.', 'minpin'));
  const news = waits ? awaiting() : writes && sent();
  return (
    <>
      <div ref={top} tabIndex={-1} class={appStyles.success}>
        <span class={appStyles.successIcon}><Icon name="check" size={26} /></span>
        <div class={appStyles.successTitle}>{waits ? __('Booking Received!', 'minpin') : __('Booking Confirmed!', 'minpin')}</div>
        {news && <p class={appStyles.successMeta}>{news}</p>}
        {asksAccount && (
          <p class={appStyles.successMeta}>
            {__('If a new account can be created for this address, we’ll email you a link to choose a password. If you already have one, just sign in.', 'minpin')}
          </p>
        )}
      </div>
      {visits.length > 0 && (
        <ul class={styles.visits}>
          {visits.map((visit, i) => (
            <li key={i} class={styles.visit}>
              <strong>{visit.title}</strong>
              <span>{whenOf(visit, settings)}</span>
              {visit.details.map((line) => <span key={line} class={styles.detail}>{line}</span>)}
            </li>
          ))}
          {total !== undefined && (
            <li class={styles.total}>
              <span>{__('Total', 'minpin')}</span>
              <span>{priceLabel(total, settings)}</span>
            </li>
          )}
        </ul>
      )}
      {booking?.paysLater?.instructions && (
        <section class={appStyles.payHow}>
          <h3>{__('How to pay', 'minpin')}</h3>
          <p>{sprintf(/* translators: %s: amount. */ __('To pay: %s', 'minpin'), formatPrice(booking.paysLater.amount, settings))}</p>
          <p>{booking.paysLater.instructions}</p>
        </section>
      )}
      {visits.length > 0 && visits.every((visit) => visit.startGmt) && <AddToCalendar visits={visits} uid={booking.uid} />}
      <Button variant="secondary" type="button" className={styles.again} onClick={onAgain}>{__('Book again', 'minpin')}</Button>
    </>
  );
}
