/**
 * Availability store for the AppointmentForm widget.
 *
 * GET /availability returns { service_id, timezone, timezone_source, slots }
 * where each slot is { start_gmt, end_gmt, employee_id, location_id, seats_available }
 * (UTC instants only — see AvailabilitySerializer.php). There is no per-slot
 * date/start_time field; this store derives both from start_gmt + the response's
 * timezone so the calendar/time-slot UI can group slots by local calendar day.
 */
import { signal } from '@preact/signals';
import { errorMessage } from '../core/errors.js';

/**
 * Split a UTC ISO instant into local 'YYYY-MM-DD' / 'HH:mm' strings for the given
 * timezone. `timeZone` may be an IANA zone name (e.g. 'Europe/Berlin'), 'UTC', or
 * a fixed UTC-offset string like '+00:00'/'-05:00' — whatever the site's timezone
 * setting produces (a manually-configured UTC-offset site returns the offset
 * string from wp_timezone_string(), not a named zone), all of which modern
 * Intl.DateTimeFormat implementations accept as `timeZone`.
 *
 * Falls back to 'UTC' if the given timeZone is invalid, rather than throwing.
 *
 * @param {string} isoUtc UTC instant, e.g. '2026-09-21T09:00:00Z'.
 * @param {string} timeZone IANA zone name, 'UTC', or a fixed offset like '+00:00'.
 * @returns {{ date: string, time: string }}
 */
export function gmtToLocalParts(isoUtc, timeZone) {
  const dt = new Date(isoUtc);
  const formatOptions = {
    year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  };
  let parts;
  try {
    parts = new Intl.DateTimeFormat('en-US', { timeZone, ...formatOptions }).formatToParts(dt);
  } catch (err) {
    parts = new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', ...formatOptions }).formatToParts(dt);
  }
  const get = (type) => parts.find((p) => p.type === type)?.value;
  return { date: `${get('year')}-${get('month')}-${get('day')}`, time: `${get('hour')}:${get('minute')}` };
}

/**
 * Today's date on the site. The visitor's own calendar day may differ: slots are built
 * and shown in the site timezone.
 *
 * @param {string|undefined} timeZone Site timezone; without it the visitor's own zone is used.
 * @returns {string} 'YYYY-MM-DD'
 */
export function todayIn(timeZone, now = new Date()) {
  return gmtToLocalParts(now.toISOString(), timeZone).date;
}

function toYmd(year, month, day) {
  const d = new Date(Date.UTC(year, month, day));
  return d.toISOString().slice(0, 10);
}

/**
 * Query range of one calendar month. `to` of GET /availability is exclusive, so the
 * range ends on the first day of the next month.
 *
 * @param {number} year
 * @param {number} month 0-based, as in Date.
 */
export function monthRange(year, month) {
  return { dateFrom: toYmd(year, month, 1), dateTo: toYmd(year, month + 1, 1) };
}

/** Query range of a single day. @param {string} date 'YYYY-MM-DD' */
export function dayRange(date) {
  const [y, m, d] = date.split('-').map(Number);
  return { dateFrom: date, dateTo: toYmd(y, m - 1, d + 1) };
}

/**
 * First range loaded for a selection: from today to the end of the month that the next
 * 30 days reach. The calendar may open on either month without another request, so
 * neither may be loaded partially.
 *
 * @param {string} today 'YYYY-MM-DD'
 */
export function initialRange(today) {
  const [y, m, d] = today.split('-').map(Number);
  const [lastY, lastM] = toYmd(y, m - 1, d + 30).split('-').map(Number);
  return { dateFrom: today, dateTo: toYmd(lastY, lastM, 1) };
}

export function createAvailabilityStore(apiClient) {
  const slots = signal([]);
  const timezone = signal('UTC');
  const loading = signal(false);
  const error = signal(null);
  const cache = new Map();
  // Slots of successive ranges add up while the selection (service/employee/location)
  // stays the same; a new selection starts over and outdates requests still in flight.
  let selection = null;
  let generation = 0;
  let pending = 0;
  // Ranges of the current selection being loaded, and those that failed (key → request).
  const inFlight = new Set();
  const failed = new Map();

  function mergeRange(dateFrom, dateTo, rangeSlots) {
    const outside = slots.value.filter((s) => s.date < dateFrom || s.date >= dateTo);
    slots.value = [...outside, ...rangeSlots];
  }

  /** Forgets everything loaded: the selection the slots belong to is about to change. */
  function reset() {
    selection = null;
    generation += 1;
    pending = 0;
    inFlight.clear();
    failed.clear();
    cache.clear();
    error.value = null;
    loading.value = false;
    slots.value = [];
  }

  async function fetchSlots({ serviceId, employeeId, locationId, dateFrom, dateTo }) {
    if (!serviceId || !dateFrom || !dateTo) return;
    const requested = `${serviceId}-${employeeId || 0}-${locationId || 0}`;
    if (requested !== selection) {
      selection = requested;
      generation += 1;
      pending = 0;
      inFlight.clear();
      failed.clear();
      error.value = null;
      loading.value = false;
      slots.value = [];
    }
    const cacheKey = `${requested}-${dateFrom}-${dateTo}`;
    if (inFlight.has(cacheKey)) return;
    failed.delete(cacheKey);
    if (failed.size === 0) error.value = null;
    if (cache.has(cacheKey)) {
      const cached = cache.get(cacheKey);
      mergeRange(dateFrom, dateTo, cached.slots);
      timezone.value = cached.timezone;
      return;
    }
    const startedIn = generation;
    pending += 1;
    inFlight.add(cacheKey);
    loading.value = true;
    try {
      const params = { service_id: serviceId, from: dateFrom, to: dateTo };
      if (employeeId) params.employee_id = employeeId;
      if (locationId) params.location_id = locationId;
      const data = await apiClient.get('/availability', params, {});
      if (startedIn !== generation) return;
      const tz = data.timezone || 'UTC';
      const flatSlots = (Array.isArray(data.slots) ? data.slots : []).map((s) => {
        const { date, time } = gmtToLocalParts(s.start_gmt, tz);
        return {
          date,
          time,
          startGmt: s.start_gmt,
          endGmt: s.end_gmt,
          employeeId: s.employee_id,
          locationId: s.location_id,
          seatsAvailable: s.seats_available,
          price: s.price,
        };
      });
      cache.set(cacheKey, { slots: flatSlots, timezone: tz });
      mergeRange(dateFrom, dateTo, flatSlots);
      timezone.value = tz;
    } catch (err) {
      if (startedIn === generation) {
        failed.set(cacheKey, { serviceId, employeeId, locationId, dateFrom, dateTo });
        error.value = errorMessage(err);
      }
    } finally {
      if (startedIn === generation) {
        inFlight.delete(cacheKey);
        pending -= 1;
        loading.value = pending > 0;
      }
    }
  }

  /** Loads again every range of the current selection that failed to load. */
  function retry() {
    return Promise.all([...failed.values()].map(fetchSlots));
  }

  /**
   * @param {(slot: object) => boolean} [accept] leaves out slots that do not suit this booking
   * @returns {string[]} Sorted unique local 'YYYY-MM-DD' dates that have at least one slot.
   */
  function getDatesWithSlots(accept = () => true) {
    const dateSet = new Set(slots.value.filter(accept).map((s) => s.date));
    return Array.from(dateSet).sort();
  }

  /**
   * @param {string} date 'YYYY-MM-DD'
   * @param {(slot: object) => boolean} [accept] leaves out slots that do not suit this booking
   * @returns {Array} Slots for that local date, sorted by local time, with at
   *   most one entry per unique local time (GET /availability returns one raw
   *   slot per (time, employee) pair, so when no specific employee/location is
   *   selected the same local time can appear multiple times — this collapses
   *   those down to the cheapest slot for that time (the first of equal ones), keeping its
   *   employeeId/locationId/startGmt/endGmt/seatsAvailable). When a specific employee or
   *   location IS selected, fetchSlots already filters server-side, so there's
   *   normally nothing to collapse.
   */
  function getSlotsForDate(date, accept = () => true) {
    const forDate = slots.value
      .filter((s) => s.date === date && accept(s))
      .sort((a, b) => a.time.localeCompare(b.time) || (Number(a.price) || 0) - (Number(b.price) || 0));
    const seen = new Set();
    const deduped = [];
    for (const s of forDate) {
      if (seen.has(s.time)) continue;
      seen.add(s.time);
      deduped.push(s);
    }
    return deduped;
  }

  function clearCache() { cache.clear(); }

  return { slots, timezone, loading, error, fetchSlots, retry, reset, clearCache, getDatesWithSlots, getSlotsForDate };
}
