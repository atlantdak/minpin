import { z } from 'zod';

export const ServiceCategorySchema = z.object({
  id: z.number(),
  name: z.string(),
  sort_order: z.number(),
  services_count: z.number(),
});

export type ServiceCategory = z.infer<typeof ServiceCategorySchema>;

/** Server limit (ServiceCategory::NAME_MAX). */
export const CATEGORY_NAME_MAX = 200;
