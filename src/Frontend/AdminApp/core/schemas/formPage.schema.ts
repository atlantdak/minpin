import { z } from 'zod';

/** GET and POST /form-page: the published page with the booking form. */
export const FormPageSchema = z.object({
  page: z.object({
    title: z.string(),
    url: z.string(),
    /** null: the viewer may not edit it in WordPress. */
    edit_url: z.string().nullable(),
  }).nullable(),
  can_create: z.boolean(),
});

export type FormPage = z.infer<typeof FormPageSchema>;
