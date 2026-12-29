import type { ServiceEntity } from '@core/schemas/services.schema';

/** The API fields a copy takes over; the server fills in the rest. */
const COPIED = [
  'description', 'image_url', 'type', 'duration_minutes', 'buffer_before_minutes', 'buffer_after_minutes',
  'capacity_mode', 'min_capacity', 'max_capacity', 'multiply_price', 'quantity_label', 'price', 'cost_basis',
  'default_timezone', 'default_employee_id', 'default_location_id', 'category_id', 'employees', 'employee_overrides',
  'color', 'sort_order', 'deposit_type', 'deposit_amount', 'min_booking_advance', 'max_booking_advance',
  'time_step_override', 'notification_notice_1', 'notification_notice_2',
] as const;

/** Create payload for "Duplicate": inactive until someone has looked at it. */
export function copyOfService(service: ServiceEntity): Record<string, unknown> {
  const copy: Record<string, unknown> = { name: `${service.name} (copy)`, status: 'draft' };
  for (const key of COPIED) {
    const value = service[key];
    if (value !== null && value !== undefined && !(key === 'employee_overrides' && service.employee_overrides.length === 0)) copy[key] = value;
  }
  return copy;
}
