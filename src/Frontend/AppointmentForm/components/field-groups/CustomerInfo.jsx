import { DEFAULT_CONTACT_FIELDS } from '../../core/contact-fields.js';
import { __ } from '../../core/i18n.js';
import { Input } from '../ui/Input.jsx';
import { PhoneField } from './PhoneField.jsx';
import { AccountOptIn } from './AccountOptIn.jsx';
import styles from '../../styles/field-groups.module.css';

/** The owner's words, else those of the form. */
function ContactField({ field, hasLastName, customer, errors, onInput, onChange, phoneCodes }) {
  const { name, required } = field;
  const placeholder = field.placeholder || undefined;
  const common = { onInput, placeholder, required };
  switch (name) {
    case 'name':
      return <Input {...common} label={field.label || (hasLastName ? __('First name', 'minpin') : __('Full Name', 'minpin'))} autoComplete={hasLastName ? 'given-name' : 'name'} value={customer.name} error={errors?.name} />;
    case 'last_name':
      return <Input {...common} label={field.label || __('Last name', 'minpin')} autoComplete="family-name" value={customer.lastName || ''} />;
    case 'email':
      return <Input {...common} label={field.label || __('Email', 'minpin')} type="email" autoComplete="email" value={customer.email} error={errors?.email} />;
    case 'phone':
      return <PhoneField label={field.label} placeholder={placeholder} required={required} phone={customer.phone} country={customer.phoneCountry} codes={phoneCodes} error={errors?.phone} onChange={onChange} />;
    default:
      return <Input {...common} label={field.label || __('Notes', 'minpin')} value={customer.notes} placeholder={placeholder || __('Any special requests...', 'minpin')} />;
  }
}

export function CustomerInfo({ customer, errors, onChange, disabled, offerAccount, phoneCodes, contactFields = DEFAULT_CONTACT_FIELDS, children }) {
  const handle = (field) => (e) => onChange({ [field]: e.target.value });
  const hasLastName = contactFields.some(({ name }) => name === 'last_name');
  return (
    <div class={`${styles.group} ${disabled ? styles.groupDisabled : ''}`}>
      <h3 class={styles.groupTitle}>{__('Your Details', 'minpin')}</h3>
      {contactFields.map((field) => <ContactField key={field.name} field={field} hasLastName={hasLastName} customer={customer} errors={errors} phoneCodes={phoneCodes} onChange={onChange} onInput={handle(field.name === 'last_name' ? 'lastName' : field.name)} />)}
      {children}
      {offerAccount && <AccountOptIn checked={customer.createAccount === true} onChange={(createAccount) => onChange({ createAccount })} />}
      <input
        type="text"
        name="website"
        value={customer.website || ''}
        onInput={handle('website')}
        tabIndex="-1"
        autoComplete="off"
        aria-hidden="true"
        style={{ position: 'absolute', left: '-9999px', width: '1px', height: '1px', opacity: 0 }}
      />
    </div>
  );
}
