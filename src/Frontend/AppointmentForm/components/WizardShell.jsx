import { __, sprintf } from '../core/i18n.js';
import { ProgressBar } from './ProgressBar.jsx';
import { StepNavigation } from './StepNavigation.jsx';
import { Icon } from './ui/Icon.jsx';
import styles from '../styles/wizard.module.css';

/**
 * The sheet of the form: what is on top, the step and the buttons.
 *
 * layout "accordion" shows every step as a line: those behind with what was chosen (valueOf), the
 * present one open. aside — the booking so far, beside the step where there is room for it.
 */
export function WizardShell({
  steps, currentStep, onPrev, onNext, onStep, canProceed, missing, hint, isSubmitting, contentRef, top, note, aside, valueOf, layout = 'steps', children,
}) {
  const content = <div ref={contentRef} class={styles.stepContent} tabIndex={-1}>{children}</div>;
  const nav = (more) => (
    <StepNavigation
      currentStep={currentStep} totalSteps={steps.length}
      onPrev={onPrev} onNext={onNext}
      canProceed={canProceed} missing={missing} hint={hint} isSubmitting={isSubmitting} {...more}
    />
  );

  if (layout === 'accordion') {
    return (
      <div class={styles.sheet}>
        {top}
        <ol class={styles.lines}>
          {steps.map((step, i) => {
            const isDone = i < currentStep;
            const value = isDone ? valueOf?.(step) : null;
            return (
              <li key={step.id} class={`${styles.line} ${i === currentStep ? styles.lineOpen : ''}`} aria-current={i === currentStep ? 'step' : undefined}>
                <div class={styles.lineHead}>
                  <span class={`${styles.lineMark} ${isDone ? styles.lineDone : ''}`} aria-hidden="true">{isDone ? <Icon name="check" size={14} /> : i + 1}</span>
                  <span class={styles.lineText}>
                    <span class={styles.lineTitle}>{step.title}</span>
                    {value && <span class={styles.lineValue}>{value}</span>}
                  </span>
                  {isDone && (
                    <button type="button" class={styles.lineEdit} disabled={isSubmitting} onClick={() => onStep(i)} aria-label={sprintf(/* translators: %s: name of a step of the form. */ __('Change “%s”', 'minpin'), step.title)}>{__('Change', 'minpin')}</button>
                  )}
                </div>
                {i === currentStep && <div class={styles.lineBody}>{content}{nav({ withBack: false })}</div>}
              </li>
            );
          })}
        </ol>
      </div>
    );
  }

  return (
    <>
      <div class={styles.sheet}>
        {top}
        <ProgressBar steps={steps} currentStep={currentStep} onStep={isSubmitting ? undefined : onStep} />
        {aside ? <div class={styles.sides}>{content}<div class={styles.aside}>{aside}</div></div> : content}
      </div>
      {nav({ note: aside ? undefined : note })}
    </>
  );
}
