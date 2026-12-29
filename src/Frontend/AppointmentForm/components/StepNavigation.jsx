import { __ } from '../core/i18n.js';
import { Button } from './ui/Button.jsx';
import styles from '../styles/wizard.module.css';

/**
 * note — what is chosen so far: {title, when}, next to the button that takes it further.
 * missing — what the step still needs: the button can be pressed all the same and then says it, in hint.
 */
export function StepNavigation({ currentStep, totalSteps, onPrev, onNext, canProceed = true, missing = '', hint = '', isSubmitting = false, note, withBack = true }) {
  const isLast = currentStep === totalSteps - 1;
  return (
    <div class={styles.nav}>
      {withBack && currentStep > 0 && (
        <Button variant="secondary" type="button" onClick={onPrev} disabled={isSubmitting}>{__('Back', 'minpin')}</Button>
      )}
      {hint && <div class={`${styles.note} ${styles.hint}`} role="alert">{hint}</div>}
      {!hint && note && (
        <div class={styles.note}>
          <span class={styles.noteTitle}>{note.title}</span>
          {note.when && <span class={styles.noteWhen}>{note.when}</span>}
        </div>
      )}
      <Button type="button" className={styles.next} onClick={onNext} disabled={!canProceed || isSubmitting} data-missing={missing || undefined}>
        {isSubmitting ? __('Submitting...', 'minpin') : isLast ? __('Book now', 'minpin') : __('Next', 'minpin')}
      </Button>
    </div>
  );
}
