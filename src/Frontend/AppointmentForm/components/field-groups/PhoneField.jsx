import { useMemo } from 'preact/hooks';
import { __, locale } from '../../core/i18n.js';
import { countryOf } from '../../core/phone.js';
import { useFieldId } from '../../hooks/useFieldId.js';
import styles from '../../styles/ui.module.css';

/** "Ukraine (+380)", by name in the language of the form. */
function countryOptions(codes) {
  const names = new Intl.DisplayNames(locale || undefined, { type: 'region' });
  return Object.entries(codes)
    .map(([value, code]) => ({ value, name: names.of(value), code }))
    .sort((a, b) => a.name.localeCompare(b.name, locale));
}

export function PhoneField({ label, placeholder, phone, country, codes = {}, required, error, onChange }) {
  const id = useFieldId();
  const options = useMemo(() => countryOptions(codes), [codes]);

  function handleInput(e) {
    const typed = e.target.value;
    onChange({ phone: typed, ...(typed.trim().startsWith('+') ? { phoneCountry: countryOf(typed, codes, country) } : {}) });
  }

  function handleCountry(e) {
    // The code typed by hand gives way to the one chosen now.
    const typed = phone.trim();
    const old = codes[country];
    onChange({ phoneCountry: e.target.value, phone: old && typed.startsWith(old) ? typed.slice(old.length).trim() : typed });
  }

  return (
    <div class={styles.fieldGroup}>
      <label class={`${styles.label} ${required ? styles.required : ''}`} for={id}>{label || (required ? __('Phone', 'minpin') : __('Phone (optional)', 'minpin'))}</label>
      <div class={styles.phone}>
        {options.length > 0 && (
          <span class={styles.phoneCode}>
            <span aria-hidden="true">{codes[country] ? `${country} ${codes[country]}` : '+'}</span>
            <select value={country || ''} onChange={handleCountry} aria-label={__('Country code', 'minpin')} autoComplete="off">
              <option value="">{__('No country code', 'minpin')}</option>
              {options.map(({ value, name, code }) => <option key={value} value={value}>{`${name} (${code})`}</option>)}
            </select>
          </span>
        )}
        <input
          id={id} type="tel" autoComplete="tel" value={phone} onInput={handleInput} placeholder={placeholder} required={required}
          class={`${styles.input} ${error ? styles.inputError : ''}`}
          aria-invalid={error ? 'true' : undefined}
          aria-describedby={error ? `${id}-error` : undefined}
        />
      </div>
      {error && <p id={`${id}-error`} class={styles.errorText}>{error}</p>}
    </div>
  );
}
