import { __ } from './i18n.js';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const PHONE_RE = /^[+\d(][\d\s\-().]{6,}$/;

export function validateField(value, rules = {}) {
  const isEmpty = value === '' || value === null || value === undefined;
  if (rules.required && isEmpty) {
    if (rules.type === 'selection') return __('Please make a selection', 'minpin');
    return __('This field is required', 'minpin');
  }
  if (isEmpty) return null;
  if (rules.type === 'selection' && rules.required) {
    return Number(value) > 0 ? null : __('Please make a selection', 'minpin');
  }
  if (rules.type === 'email' && !EMAIL_RE.test(String(value))) {
    return __('Invalid email address', 'minpin');
  }
  if (rules.type === 'phone' && !PHONE_RE.test(String(value))) {
    return __('Invalid phone number', 'minpin');
  }
  return null;
}

export function validateStep(fields) {
  const errors = {};
  for (const [key, { value, rules }] of Object.entries(fields)) {
    const error = validateField(value, rules);
    if (error) errors[key] = error;
  }
  return errors;
}
