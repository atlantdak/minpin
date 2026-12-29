// Shape of minpin/v1/setup (SetupController): the request for an AI and what its file would create.
import { z } from 'zod';

export const SetupPromptSchema = z.object({ prompt: z.string() });

const SetupItemSchema = z.object({
  kind: z.enum(['currency', 'location', 'category', 'employee', 'service', 'form']),
  name: z.string(),
  details: z.string(),
  /** Records with a name that is on the site already are kept as they are. */
  action: z.enum(['create', 'keep']),
  note: z.string(),
});

export const SetupPlanSchema = z.object({
  ok: z.boolean(),
  /** Each names its place in the file. */
  errors: z.array(z.string()),
  items: z.array(SetupItemSchema),
  notes: z.array(z.string()),
  create: z.number(),
});

export type SetupItem = z.infer<typeof SetupItemSchema>;
export type SetupPlan = z.infer<typeof SetupPlanSchema>;
