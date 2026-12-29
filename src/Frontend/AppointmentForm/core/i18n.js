// Translations of the public form. The page prints them next to the settings
// (AppointmentFormShortcode), in the language of the site; without them texts stay English.

function readShared() {
  try {
    return JSON.parse(document.getElementById('minpin-appointment-form-shared').textContent) || {};
  } catch {
    return {};
  }
}

const shared = readShared();
const texts = shared.i18n || {};

/** Language of dates and times: undefined (nothing printed) means the language of the browser. */
export const locale = shared.locale || undefined;

/** The domain is for the tool that collects texts (tools/i18n). */
export function __(text, _domain) {
  return texts[text]?.[0] || text;
}

/** %s, %d and their numbered forms like %2$s, nothing else. */
export function sprintf(format, ...args) {
  let next = 0;
  return format.replace(/%(?:(\d+)\$)?[sd]/g, (_match, position) => String(args[position ? position - 1 : next++]));
}
