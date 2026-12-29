// The price, duration and number of people one employee has for a service; what is not their own is the service's.
import { __ } from '@core/i18n';
import type { ServiceEntity } from '@core/schemas/services.schema';

export interface OwnTerms {
  employee_id: number;
  price: string | null;
  duration_minutes: number | null;
  min_capacity: number | null;
  max_capacity: number | null;
}

type WithTerms = Pick<ServiceEntity, 'price' | 'duration_minutes'> & { employee_overrides?: OwnTerms[] };

export function ownTerms(service: { employee_overrides?: OwnTerms[] } | undefined, employeeId: number | null | undefined): OwnTerms | undefined {
  return service?.employee_overrides?.find((o) => o.employee_id === employeeId);
}

/** What a visit to this employee costs and how long it takes. */
export function termsFor(service: WithTerms, employeeId: number | null | undefined): { price: string; duration_minutes: number } {
  const own = ownTerms(service, employeeId);
  return { price: own?.price ?? service.price, duration_minutes: own?.duration_minutes ?? service.duration_minutes };
}

export const isEmptyTerms = (o: OwnTerms): boolean =>
  !o.price && o.duration_minutes === null && o.min_capacity === null && o.max_capacity === null;

/** The rules of EmployeeOverrides.php, told before the save. */
export function termsErrors(o: OwnTerms, service: { is_group_service: boolean; min_capacity: number; max_capacity: number }): Partial<Record<keyof OwnTerms, string>> {
  const errors: Partial<Record<keyof OwnTerms, string>> = {};
  if (o.price && !/^\d{1,8}(\.\d{1,2})?$/.test(o.price)) errors.price = __('Enter a number, for example 12.50', 'minpin');
  if (o.duration_minutes !== null && (!Number.isInteger(o.duration_minutes) || o.duration_minutes < 1 || o.duration_minutes > 1440)) {
    errors.duration_minutes = __('1 to 1440 minutes', 'minpin');
  }
  if (service.is_group_service && (o.min_capacity !== null || o.max_capacity !== null)) {
    const [min, max] = [o.min_capacity ?? service.min_capacity, o.max_capacity ?? service.max_capacity];
    if (min < 1 || max < 1) errors.max_capacity = __('1 or more', 'minpin');
    else if (min > max) errors.max_capacity = __('Must not be less than “Fewest people”', 'minpin');
  }
  return errors;
}
