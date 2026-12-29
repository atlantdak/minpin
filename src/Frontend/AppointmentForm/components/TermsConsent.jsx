import { __ } from '../core/i18n.js';
import { useFieldId } from '../hooks/useFieldId.js';
import styles from '../styles/terms-consent.module.css';

/** @param {{ terms: {title: string, url: string}, error?: string|null, inputRef: object }} props */
export function TermsConsent({ terms, checked, error, disabled, onChange, inputRef }) {
  const errorId = useFieldId();
  /* translators: %s: name of the terms page, a link. */
  const [before, after] = __('I have read and accept %s', 'minpin').split('%s');
  return (
    <div class={styles.wrap}>
      <label class={styles.label}>
        <input
          ref={inputRef}
          type="checkbox"
          checked={checked}
          disabled={disabled}
          aria-required="true"
          aria-invalid={error ? 'true' : undefined}
          aria-describedby={error ? errorId : undefined}
          onChange={(e) => onChange(e.target.checked)}
        />
        <span>
          {before}
          <a href={terms.url} target="_blank" rel="noopener">
            {terms.title || __('the terms and conditions', 'minpin')}
            <span class={styles.srOnly}> {__('(opens in a new tab)', 'minpin')}</span>
          </a>
          {after}
        </span>
      </label>
      {error && <p id={errorId} class={styles.error}>{error}</p>}
    </div>
  );
}
