/**
 * "Book now" of the catalogue blocks: a link to the page of the form with the choice in the query
 * (BookingLink.php). Anybody can type an address, so nothing in it is trusted: only records the
 * form itself offers are taken, and only together when they go together.
 */

const PARAMETERS = { serviceId: 'minpin_service', employeeId: 'minpin_employee', locationId: 'minpin_location', categoryId: 'minpin_category' };

/** @returns {{serviceId?: number, employeeId?: number, locationId?: number, categoryId?: number}} */
export function choiceIn(search) {
  const query = new URLSearchParams(search);
  return Object.fromEntries(Object.entries(PARAMETERS)
    .filter(([, name]) => /^[1-9]\d{0,9}$/.test(query.get(name) ?? ''))
    .map(([key, name]) => [key, Number(query.get(name))]));
}

/** An empty list of places means "any", as everywhere in the form. */
const allows = (ids, id) => !id || !ids || ids.length === 0 || ids.includes(id);

/**
 * The services that fit the choice: somebody does them, at the chosen place, in the chosen category.
 * A service without employees fits nothing: the server refuses to book it.
 */
export function servicesFor(choice, { services, employees, employeeLocations }) {
  const staff = employees.filter((e) => (!choice.employeeId || e.id === choice.employeeId)
    && allows(employeeLocations[e.id], choice.locationId));
  return services.filter((s) => (!choice.serviceId || s.id === choice.serviceId)
    && (!choice.categoryId || s.category_id === choice.categoryId)
    && allows(s.locations, choice.locationId)
    && staff.some((e) => s.employees.includes(e.id)));
}

/**
 * What of the choice can be booked, or null. The service matters most: an employee who does not do
 * it, or a location without it, is left out.
 */
export function checkedChoice(raw, catalogue) {
  const known = {
    serviceId: catalogue.services, employeeId: catalogue.employees, locationId: catalogue.locations,
  };
  const choice = {};
  for (const key of Object.keys(PARAMETERS)) {
    if (!raw[key] || (known[key] && !known[key].some((x) => x.id === raw[key]))) continue;
    const next = { ...choice, [key]: raw[key] };
    if (servicesFor(next, catalogue).length > 0) Object.assign(choice, next);
  }
  return Object.keys(choice).length > 0 ? choice : null;
}

/** Calls back with the choice of a pressed "Book now"; a click it refuses opens the link. */
export function onBookingLink(take) {
  const listener = (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.('a[data-minpin-book]');
    if (link && take(choiceIn(link.search))) event.preventDefault();
  };
  document.addEventListener('click', listener);
  return () => document.removeEventListener('click', listener);
}
