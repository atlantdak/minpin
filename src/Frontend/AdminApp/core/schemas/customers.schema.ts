export interface CustomerStats {
  total_bookings: number;
  /** Absent without minpin_read_payments. */
  total_spent?: string;
  last_booking_gmt: string | null;
}

export interface CustomerProvenance {
  created_from_booking_id: number | null;
  match_method: string | null;
  match_confidence: number | null;
  potential_duplicate_of: number | null;
}

export interface CustomerEntity {
  id: number;
  name: string;
  /** Absent, like the contacts, notes and dates, for a branch manager. */
  first_name?: string;
  last_name?: string;
  email?: string | null;
  phone?: string | null;
  phone_e164?: string | null;
  wp_user_id?: number | null;
  notes?: string | null;
  is_erased: boolean;
  stats: CustomerStats;
  provenance?: CustomerProvenance;
  /** Only in the card, and only for a viewer who may erase and delete. */
  removal?: {
    /** Error code of the refusal to delete, e.g. minpin_retention_required. */
    delete_refused: string | null;
    /** Add-ons that kept their data when the customer was erased. */
    failed_addons: string[];
  };
  date_created?: string;
  date_created_gmt?: string;
  date_modified_gmt?: string;
}

export interface CustomerFormData {
  first_name?: string;
  last_name?: string;
  email?: string | null;
  phone?: string | null;
  notes?: string | null;
  wp_user_id?: number | null;
}

export function toRequestPayload(data: CustomerFormData): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  for (const key of ['first_name', 'last_name', 'email', 'phone', 'notes', 'wp_user_id'] as const) {
    if (key in data) out[key] = data[key];
  }
  return out;
}
