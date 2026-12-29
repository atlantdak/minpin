import { useEffect, useRef, useState } from 'preact/hooks';
import { __ } from '../core/i18n.js';
import { choiceIn, onBookingLink } from '../core/booking-link.js';
import { returnedPayment } from '../core/payment-return.js';
import { AppointmentForm } from './AppointmentForm.jsx';
import { Button } from './ui/Button.jsx';
import { Icon } from './ui/Icon.jsx';
import styles from '../styles/popup.module.css';

/** A button that opens the form in a window. The form is loaded when it is opened the first time. */
export function FormLauncher({ container, text }) {
  const [takesLinks] = useState(() => document.querySelector('.minpin-appointment-form') === container);
  // Back from paying, or by a "Book now" of another page: what the customer came for is in the window.
  const [called] = useState(() => Boolean(returnedPayment()) || (takesLinks && Object.keys(choiceIn(window.location.search)).length > 0));
  const [choice, setChoice] = useState(null);
  const [mounted, setMounted] = useState(called);
  const wasMounted = useRef(called);
  const dialog = useRef(null);

  function open() {
    wasMounted.current = true;
    setMounted(true);
    if (!dialog.current.open) dialog.current.showModal();
  }
  useEffect(() => { if (called) open(); }, []);
  useEffect(() => (takesLinks ? onBookingLink((picked) => {
    const isFirst = !wasMounted.current;
    if (isFirst) setChoice(picked);
    open();
    return isFirst; // afterwards the form itself takes the choice, or leaves the click to the browser
  }) : undefined), [takesLinks]);

  return (
    <>
      <Button type="button" className={styles.opener} onClick={open}>{text || __('Book now', 'minpin')}</Button>
      <dialog
        ref={dialog} class={styles.dialog} aria-label={text || __('Book now', 'minpin')}
        onClick={(e) => { if (e.target === dialog.current) dialog.current.close(); }}
      >
        <div class={styles.window}>
          <button type="button" class={styles.close} onClick={() => dialog.current.close()} aria-label={__('Close', 'minpin')}><Icon name="close" /></button>
          {mounted && <AppointmentForm container={container} inPopup choice={choice} />}
        </div>
      </dialog>
    </>
  );
}
