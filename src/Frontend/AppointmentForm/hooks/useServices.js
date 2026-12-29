import { signal } from '@preact/signals';
import { errorMessage } from '../core/errors.js';

export function createServicesStore(apiClient) {
  const services = signal([]);
  const employees = signal([]);
  const locations = signal([]);
  // employee_id -> location_ids[], from schedule rows (see EmployeeLocationsController).
  // Empty/missing entry means "no schedule-derived location constraint" — matches the
  // filterByServiceIds convention (empty allowlist = unrestricted).
  const employeeLocations = signal({});
  const loading = signal(false);
  const error = signal(null);

  async function fetchAll() {
    loading.value = true;
    error.value = null;
    // The order staff set for the catalogue.
    const inOrder = { per_page: 100, orderby: 'sort_order', order: 'asc' };
    try {
      const [svc, emp, loc, empLoc] = await Promise.all([
        apiClient.get('/services', { status: 'active', ...inOrder }),
        apiClient.get('/employees', inOrder),
        apiClient.get('/locations', inOrder),
        apiClient.get('/employee-locations'),
      ]);
      // Nobody does it yet: there are no times to offer.
      services.value = svc.filter((service) => service.employees?.length !== 0);
      employees.value = emp;
      locations.value = loc;
      employeeLocations.value = Object.fromEntries(
        empLoc.map((row) => [row.employee_id, row.location_ids]),
      );
    } catch (err) {
      error.value = errorMessage(err);
    } finally {
      loading.value = false;
    }
  }

  return { services, employees, locations, employeeLocations, loading, error, fetchAll };
}
