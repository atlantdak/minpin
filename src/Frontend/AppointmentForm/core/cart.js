import { __, sprintf } from './i18n.js';
import { ownTerms, priceFor } from './own-terms.js';

/** As many as POST /bookings/public accepts. */
export const MAX_SERVICES = 10;

/** Services the customer has already chosen: an item just added is still empty. */
export function chosenItems(cart) {
  return cart.filter((item) => item.serviceId);
}

export function isComplete(item) {
  return Boolean(item?.serviceId && item.date && item.time);
}

/**
 * How many people one visit takes. Only a group service takes more than one. An employee may have
 * limits of their own; while nobody is chosen, whatever any of them takes is possible.
 */
export function peopleRange(service, employeeId = null) {
  if (service?.capacity_mode !== 'group') return { min: 1, max: 1 };
  const people = employeeId || !service.employees?.length ? [employeeId] : service.employees;
  const limits = people.map((id) => {
    const own = ownTerms(service, id);
    return [own?.min_capacity ?? service.min_capacity ?? 1, own?.max_capacity ?? service.max_capacity ?? 1];
  });
  return { min: Math.min(...limits.map(([min]) => min)), max: Math.max(...limits.map(([, max]) => max)) };
}

/** The same number of people, or the nearest one this employee takes. */
export function fitPeople(service, employeeId, people = 1) {
  const { min, max } = peopleRange(service, employeeId);
  return Math.min(Math.max(people, min), max);
}

/** What the cart keeps of a chosen service. */
export function itemFor(service, employeeId = null) {
  return {
    serviceId: service.id,
    price: priceFor(service, employeeId),
    perPerson: service.multiply_price !== false,
    capacity: peopleRange(service, employeeId).min,
  };
}

/** "Guests: 3", in the word the owner gave them. */
export function peopleLabel(service, people) {
  return sprintf(/* translators: 1: Guests, Seats or another name; 2: how many of them. */ __('%1$s: %2$s', 'minpin'), service?.quantity_label || __('People', 'minpin'), people);
}

const MINUTE = 60000;
const ms = (iso) => new Date(iso).getTime();

/**
 * Whether the slot is still free next to the other services of the same booking. The same rule as
 * AvailabilityCalculator::calculateFreeCapacity(): an employee does one thing at a time, buffers
 * included; only a group service takes several people at exactly the same time and place.
 *
 * @param {object} slot a slot of the availability store
 * @param {object} service the service the slot is for, as in GET /services
 * @param {object[]} others complete cart items
 * @param {object[]} services
 * @param {number} people in the visit the slot is for
 */
export function fitsBeside(slot, service, others, services, people = 1) {
  const buffers = (svc) => [(svc?.buffer_before_minutes || 0) * MINUTE, (svc?.buffer_after_minutes || 0) * MINUTE];
  const limits = peopleRange(service, slot.employeeId);
  if (people < limits.min || people > limits.max) return false;
  const [before, after] = buffers(service);
  let seats = 0;
  for (const other of others) {
    if ((other.employeeId || other.slotEmployeeId) !== slot.employeeId) continue;
    const [otherBefore, otherAfter] = buffers(services.find((s) => s.id === other.serviceId));
    const overlaps = ms(slot.startGmt) - before < ms(other.endGmt) + otherAfter
      && ms(other.startGmt) - otherBefore < ms(slot.endGmt) + after;
    if (!overlaps) continue;
    const joins = service?.capacity_mode === 'group'
      && other.serviceId === service.id
      && other.slotLocationId === slot.locationId
      && ms(other.startGmt) === ms(slot.startGmt) && ms(other.endGmt) === ms(slot.endGmt);
    if (!joins) return false;
    seats += other.capacity || 1;
  }
  return seats + people <= (slot.seatsAvailable ?? 1);
}

/** Two services the customer would have to attend at once (with different employees), or null. */
export function overlappingPair(cart) {
  const items = cart.filter(isComplete).sort((a, b) => ms(a.startGmt) - ms(b.startGmt));
  for (let i = 1; i < items.length; i += 1) {
    const earlier = items.slice(0, i).find((item) => ms(items[i].startGmt) < ms(item.endGmt));
    if (earlier) return [earlier, items[i]];
  }
  return null;
}
