// What a role change means for the person, in words.
import { __, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import type { GuideRole, TeamMember } from '@core/schemas/team.schema';

/** Roles that see nothing until the account is linked to an employee (BookingScope). */
export const NEEDS_EMPLOYEE = ['minpin_appointment_employee', 'minpin_appointment_branch_manager'];
export const ADMINISTRATOR = 'administrator';

export const roleName = (roles: GuideRole[], key: string): string => roles.find((role) => role.key === key)?.name ?? key;

export function lockText(locked: NonNullable<TeamMember['locked']>): string {
  switch (locked) {
    case 'self':
      return __('This is you. Another administrator can change your role.', 'minpin');
    case 'administrator':
      return __('Changed on the WordPress Users screen.', 'minpin');
    default:
      return __('WordPress doesn’t let you change this user’s role.', 'minpin');
  }
}

export interface Problem {
  text: string;
  /** Without an address the row opens its own dialog to link an employee. */
  action: { label: string; to: AppRoutePatch | null } | null;
}

/** Why the person sees no bookings, and the screen where it is put right. */
export function problemOf({ problem, employee }: TeamMember): Problem | null {
  const card = employee ? { label: __('Open the employee', 'minpin'), to: { module: 'employees', view: 'edit', entityId: employee.id } } : null;
  switch (problem) {
    case null:
      return null;
    case 'no_employee':
      return {
        text: __('Sees no bookings yet: no employee is linked.', 'minpin'),
        action: { label: __('Link an employee', 'minpin'), to: null },
      };
    case 'employee_trashed':
      return { text: __('Sees no bookings: the linked employee is in the trash.', 'minpin'), action: card };
    case 'no_locations':
      return {
        text: __('Sees no bookings yet: the linked employee’s weekly schedule has no location.', 'minpin'),
        action: employee
          ? { label: __('Open the schedule', 'minpin'), to: { module: 'schedules', view: 'editor', entityId: null, params: { employee: String(employee.id) } } }
          : null,
      };
    default:
      return { text: sprintf(/* translators: %s: name of the product. */ __('Sees no bookings: the permissions of this role were changed on this site, or the %s update has not finished.', 'minpin'), brand().name), action: null };
  }
}

/** The lines under "what will change" in the dialog that gives a role. */
export function changeText(member: TeamMember, role: string, roles: GuideRole[]): string[] {
  const lost = member.roles.filter((key) => key !== role && key !== ADMINISTRATOR).map((key) => roleName(roles, key));
  return [
    /* translators: %s: names of roles. */
    ...(lost.length > 0 ? [sprintf(__('Replaces the present role: %s.', 'minpin'), lost.join(', '))] : []),
    /* translators: %s: names of WordPress roles. */
    ...(member.other_roles.length > 0 ? [sprintf(__('Other roles stay: %s.', 'minpin'), member.other_roles.join(', '))] : []),
    ...(NEEDS_EMPLOYEE.includes(role) && !member.employee
      ? [__('They will see no bookings until you link them to an employee.', 'minpin')]
      : []),
  ];
}

export function removalText(member: TeamMember): string[] {
  const left = {
    /* translators: 1: name of the product, 2: names of WordPress roles. */
    other_roles: sprintf(__('They lose the access this role gives to %1$s. Other roles stay: %2$s.', 'minpin'), brand().name, member.other_roles.join(', ')),
    subscriber: sprintf(/* translators: %s: name of the product. */ __('This is their only role on this site, so they become a WordPress Subscriber: they can sign in, but see nothing of %s.', 'minpin'), brand().name),
    no_role: __('This is their only role on this site. They will be left without any role and can’t open the dashboard.', 'minpin'),
  }[member.after_removal];
  return [
    left,
    ...(member.employee
      ? [/* translators: %s: an employee's name. */ sprintf(__('The employee “%s” stays, with their bookings and the link to this user.', 'minpin'), member.employee.name)]
      : []),
  ];
}
