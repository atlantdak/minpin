import { __ } from '../core/i18n.js';
import { Button } from './ui/Button.jsx';
import styles from '../styles/wizard.module.css';

/** note — what is chosen so far: {title, when}, next to the button that takes it further. */
export function StepNavigation({ currentStep, totalSteps, onPrev, onNext, canProceed = true, isSubmitting = false, note, withBack = true }) {
  const isLast = currentStep === totalSteps - 1;
  return (
    <div class={styles.nav}>
      {withBack && currentStep > 0 && (
        <Button variant="secondary" type="button" onClick={onPrev} disabled={isSubmitting}>{__('Back', 'minpin')}</Button>
      )}
      {note && (
        <div class={styles.note}>
          <span class={styles.noteTitle}>{note.title}</span>
          {note.when && <span class={styles.noteWhen}>{note.when}</span>}
        </div>
      )}
      <Button type="button" className={styles.next} onClick={onNext} disabled={!canProceed || isSubmitting}>
        {isSubmitting ? __('Submitting...', 'minpin') : isLast ? __('Book now', 'minpin') : __('Next', 'minpin')}
      </Button>
    </div>
  );
}
