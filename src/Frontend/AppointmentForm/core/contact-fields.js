/** The customer's own details, settings.contact_fields: ContactFields on the server. */

const field = (name, required) => ({ name, label: '', placeholder: '', required });

/** For a page printed before there were settings of them. */
export const DEFAULT_CONTACT_FIELDS = [field('name', true), field('email', true), field('phone', false), field('notes', false)];

/** A phone hidden on a page printed earlier comes back when the server needs it. */
export const requirePhone = (fields) => (fields.some(({ name }) => name === 'phone')
  ? fields.map((one) => (one.name === 'phone' ? { ...one, required: true } : one))
  : [...fields, field('phone', true)]);

const answerTo = (name, customer) => customer[name === 'last_name' ? 'lastName' : name] || '';

export const isContactFilled = (fields, customer) => fields.every(({ name, required }) => !required || answerTo(name, customer).trim() !== '');

export const fullName = ({ name, lastName }) => `${name} ${lastName || ''}`.trim();
