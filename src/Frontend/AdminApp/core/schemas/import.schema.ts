// Shape of minpin/v1/import (ImportController): other booking plugins with records on this site.
import { z } from 'zod';

const CountSchema = z.object({
  total: z.number(),
  moved: z.number(),
  /** Looked at and left out. */
  skipped: z.number(),
});

export const ImportSourceSchema = z.object({
  id: z.string(),
  name: z.string(),
  /** Its currency when it is another one than here; amounts are moved as they are. */
  currency: z.string().nullable(),
  services: CountSchema,
  employees: CountSchema,
  customers: CountSchema,
  bookings: CountSchema,
  started: z.boolean(),
  done: z.boolean(),
});

export const ImportListSchema = z.object({ items: z.array(ImportSourceSchema) });

export type ImportSource = z.infer<typeof ImportSourceSchema>;
