import { __ } from '../core/i18n.js';
import { Button } from './ui/Button.jsx';
import styles from '../styles/linked-choice.module.css';

/** Says why the list of services is short after "Book now", and opens the whole list. */
export function LinkedChoice({ names, onShowAll }) {
  return (
    <div class={styles.bar}>
      {names.length > 0 && <strong class={styles.names}>{names.join(', ')}</strong>}
      <Button variant="secondary" type="button" onClick={onShowAll}>{__('Show all services', 'minpin')}</Button>
    </div>
  );
}
