/**
 * The form in the block editor: the real services and people, made-up free times and customer, and
 * nothing is ever sent.
 */
import { __ } from './i18n.js';

const DAY = 86400000;

const SAMPLES = {
  '/services': [
    { id: 1, name: __('First visit', 'minpin'), price: '30.00', duration_minutes: 45, employees: [1, 2], locations: [] },
    { id: 2, name: __('Regular visit', 'minpin'), price: '45.00', duration_minutes: 60, employees: [1, 2], locations: [] },
  ],
  '/employees': [{ id: 1, name: 'Anna' }, { id: 2, name: 'Marco' }],
  '/locations': [],
  '/employee-locations': [],
};

/** @param {boolean} hasLastName the form asks for it apart */
export const previewCustomer = (hasLastName) => ({
  ...(hasLastName ? { name: 'Anna', lastName: 'Smith' } : { name: 'Anna Smith' }),
  email: 'anna@example.com', phone: '+1 202 555 0143',
});

/** Working days from tomorrow, every half an hour from 9 to 18 UTC. */
function freeTimes({ from, to, employee_id: employeeId, location_id: locationId }) {
  const slots = [];
  const first = Math.max(Date.parse(`${from}T00:00:00Z`), Math.floor(Date.now() / DAY) * DAY + DAY);
  for (let day = first; day < Date.parse(`${to}T00:00:00Z`); day += DAY) {
    if (new Date(day).getUTCDay() === 0) continue;
    for (let half = 18; half < 36; half += 1) {
      if (half % 5 === 1) continue; // somebody is always booked already
      slots.push({
        start_gmt: new Date(day + half * 1800000).toISOString(),
        end_gmt: new Date(day + half * 1800000 + 3600000).toISOString(),
        employee_id: employeeId || 1, location_id: locationId || 1, seats_available: 99,
      });
    }
  }
  return { timezone: 'UTC', slots };
}

export function createPreviewClient(client) {
  let services = null;
  return {
    async get(path, params = {}) {
      if (path === '/availability') return freeTimes(params);
      if (!Object.hasOwn(SAMPLES, path)) throw new Error(__('This is a preview.', 'minpin'));
      const answer = client.get(path, params).catch(() => []);
      if (path === '/services') services = answer;
      // A site without services yet is shown with samples only, not a mix.
      const isBare = (await services)?.length === 0;
      return isBare ? SAMPLES[path] : answer;
    },
    async post(path) {
      if (path === '/bookings/public') return { uid: 'preview', status: 'confirmed' };
      throw new Error(__('This is a preview.', 'minpin'));
    },
  };
}
