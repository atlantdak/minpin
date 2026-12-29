// Shapes of /minpin/v1/team (TeamController): who holds a MinPin role and what the roles can do.
import { z } from 'zod';

export const TeamMemberSchema = z.object({
  id: z.number(),
  /** "#12" when the name is an email the viewer may not see. */
  name: z.string(),
  email: z.string().nullable(),
  /** MinPin roles and `administrator`, by code. */
  roles: z.array(z.string()),
  /** The rest, by name. */
  other_roles: z.array(z.string()),
  employee: z.object({ id: z.number(), name: z.string() }).nullable(),
  /** The branches a branch manager works at. */
  locations: z.array(z.string()),
  /** Set when the user sees no bookings. */
  problem: z.enum(['no_employee', 'employee_trashed', 'no_locations', 'no_access']).nullable(),
  /** Why the viewer can't change the role. */
  locked: z.enum(['self', 'administrator', 'not_allowed']).nullable(),
  /** Why the viewer can't change the name, email, password or sessions. */
  account_locked: z.enum(['self', 'administrator', 'not_allowed', 'network']).nullable(),
  /** What is left once the MinPin role is gone; sent back when removing it. */
  after_removal: z.enum(['other_roles', 'subscriber', 'no_role']),
});

export const TeamPageSchema = z.object({
  items: z.array(TeamMemberSchema),
  total: z.number(),
  page: z.number(),
  per_page: z.number(),
});

export const TeamSearchSchema = z.object({ items: z.array(TeamMemberSchema) });

export const RoleGuideSchema = z.object({
  roles: z.array(z.object({ key: z.string(), name: z.string(), description: z.string(), assignable: z.boolean() })),
  groups: z.array(z.object({
    key: z.string(),
    label: z.string(),
    permissions: z.array(z.object({ key: z.string(), label: z.string(), hint: z.string().nullable(), roles: z.array(z.string()) })),
  })),
  /** What the viewer may do besides giving roles. */
  can: z.object({ invite: z.boolean(), search: z.boolean() }),
});

/** `member` is null on a network of sites: the person joins after accepting. */
export const InvitationSchema = z.object({ member: TeamMemberSchema.nullable(), mailed: z.boolean() });

export type Invitation = z.infer<typeof InvitationSchema>;
export type TeamMember = z.infer<typeof TeamMemberSchema>;
export type TeamPage = z.infer<typeof TeamPageSchema>;
export type RoleGuide = z.infer<typeof RoleGuideSchema>;
export type GuideRole = RoleGuide['roles'][number];
