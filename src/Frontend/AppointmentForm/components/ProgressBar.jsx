import { __, sprintf } from '../core/i18n.js';
import { Icon } from './ui/Icon.jsx';
import styles from '../styles/progress-bar.module.css';

/** Where the customer is. Steps behind can be opened again. */
export function ProgressBar({ steps, currentStep, onStep }) {
  if (steps.length < 2) return null;
  return (
    <nav class={styles.progress} aria-label={__('Form progress', 'minpin')}>
      {/* On a narrow form the names over the bars are hidden and this one is shown. */}
      <span class={styles.now} data-title={steps[currentStep]?.title} aria-hidden="true" />
      <ol class={styles.steps}>
        {steps.map((step, i) => (
          <li key={step.id} class={`${styles.step} ${i <= currentStep ? styles.reached : ''}`} aria-current={i === currentStep ? 'step' : undefined}>
            {i < currentStep && onStep
              ? <button type="button" class={styles.name} onClick={() => onStep(i)}><Icon name="check" size={14} />{step.title}</button>
              : <span class={styles.name}>{step.title}</span>}
          </li>
        ))}
      </ol>
      <span class={styles.count}>{sprintf(/* translators: 1: number of the step, 2: how many steps. */ __('%1$d of %2$d', 'minpin'), currentStep + 1, steps.length)}</span>
    </nav>
  );
}
