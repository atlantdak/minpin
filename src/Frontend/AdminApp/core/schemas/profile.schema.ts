// Shape of /minpin/v1/profile (ProfileController): the signed-in user's own account.
import { z } from 'zod';

export const ProfileSchema = z.object({
  name: z.string(),
  /** The sign-in name; WordPress never changes it. */
  login: z.string(),
  email: z.string(),
  /** Waits until its owner opens the link sent to it. */
  new_email: z.string().nullable(),
  /** Names, not codes. */
  roles: z.array(z.string()),
  other_sessions: z.number(),
});

export type Profile = z.infer<typeof ProfileSchema>;
