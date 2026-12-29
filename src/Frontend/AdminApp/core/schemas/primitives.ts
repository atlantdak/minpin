// src/Frontend/AdminApp/core/schemas/primitives.ts
import { z } from 'zod';

/**
 * RFC 3339 date-time with "Z" or a numeric offset (spec F41).
 *
 * zod 3 rejects offsets unless asked, but PHP writes both forms: DateTimeInterface::RFC3339
 * gives "2026-05-03T16:45:22+00:00" (Customer::formatGmt), the serializers give
 * "2026-05-03T16:45:22Z". Every admin schema uses these two helpers; the guard test
 * tests/js/admin/schemas-datetime-guard.test.ts fails on any other date-time declaration.
 */
export const isoDateTime = z.string().datetime({ offset: true });

/** isoDateTime or null — serializers send null for an empty timestamp. */
export const nullableIsoDateTime = isoDateTime.nullable();
