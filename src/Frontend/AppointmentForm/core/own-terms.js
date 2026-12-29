/** What one employee has different for a service: { price, duration_minutes, … }, null = as the service. */
export function ownTerms(service, employeeId) {
  return service?.employee_overrides?.find((o) => o.employee_id === employeeId);
}

/** The price of a visit to this employee; without one, the price of the service. */
export function priceFor(service, employeeId) {
  return ownTerms(service, employeeId)?.price ?? service?.price;
}

/**
 * The prices and durations of a service among the people who do it, lowest first.
 *
 * @param {object} service
 * @param {{id: number}[]} employees the catalogue
 * @returns {{prices: number[], minutes: number[]}} one value when everyone is the same
 */
export function termsRange(service, employees) {
  const range = (own, base) => {
    const people = employees.filter((e) => service.employees?.includes(e.id));
    const all = people.length > 0 ? people.map((e) => Number(ownTerms(service, e.id)?.[own] ?? base)) : [Number(base)];
    const [low, high] = [Math.min(...all), Math.max(...all)];
    return low === high ? [low] : [low, high];
  };
  return {
    prices: range('price', service.price),
    // `duration` is the older shape.
    minutes: range('duration_minutes', service.duration_minutes ?? service.duration),
  };
}
