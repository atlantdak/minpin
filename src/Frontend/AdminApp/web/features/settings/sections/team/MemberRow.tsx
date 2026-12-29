// One person: name, roles, the employee or branches behind the role, and what
// is missing when the role opens nothing.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { GuideRole, TeamMember } from '@core/schemas/team.schema';
import { Avatar } from '@web/components/ui/Avatar';
import { Badge } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { IconAlertTriangle, IconUser, IconUserX } from '@web/components/ui/Icons';
import { Link } from '@web/router/Link';
import { AccountMenu } from './AccountMenu';
import { ADMINISTRATOR, lockText, problemOf, roleName } from './teamText';

export interface MemberRowProps {
  member: TeamMember;
  roles: GuideRole[];
  isBusy: boolean;
  onChange: () => void;
  onRemove: () => void;
  onLink: () => void;
  onSaved: () => void;
}

export function MemberRow({ member, roles, isBusy, onChange, onRemove, onLink, onSaved }: MemberRowProps) {
  const problem = problemOf(member);
  const { employee } = member;
  return (
    <li className="team__row">
      <span aria-hidden="true"><Avatar name={member.name} /></span>
      <div className="team__who">
        <b>{member.name}</b>
        {member.email ? <span className="team__meta">{member.email}</span> : null}
        <span className="team__roles">
          {member.roles.map((role) => (
            <Badge key={role} tone={role === ADMINISTRATOR ? 'neutral' : 'brand'}>{roleName(roles, role)}</Badge>
          ))}
        </span>
        {employee ? (
          <span className="team__meta">
            {__('Employee:', 'minpin')}{' '}
            <Link to={{ module: 'employees', view: 'edit', tab: null, entityId: employee.id, params: {} }}>{employee.name}</Link>
          </span>
        ) : null}
        {member.locations.length > 0 ? (
          /* translators: %s: names of locations. */
          <span className="team__meta">{sprintf(__('Locations: %s', 'minpin'), member.locations.join(', '))}</span>
        ) : null}
        {member.roles.length > 1 && !member.roles.includes(ADMINISTRATOR) ? (
          <span className="team__meta">{__('Several roles: the narrowest view of bookings applies.', 'minpin')}</span>
        ) : null}
        {member.locked ? (
          <span className="team__meta">
            {lockText(member.locked)}
            {member.locked === 'self' ? (
              <>
                {' '}
                <Link to={{ module: 'profile', view: 'edit', tab: null, entityId: null, params: {} }}>{__('Your profile', 'minpin')}</Link>
              </>
            ) : null}
          </span>
        ) : null}
        {problem ? (
          <div className="set-note set-note--warn team__problem">
            <IconAlertTriangle size={16} />
            <span>
              {problem.text}
              {problem.action ? (
                <>
                  {' '}
                  {problem.action.to
                    ? <Link to={{ tab: null, params: {}, ...problem.action.to }}>{problem.action.label}</Link>
                    : <button type="button" className="team__fix" onClick={onLink}>{problem.action.label}</button>}
                </>
              ) : null}
            </span>
          </div>
        ) : null}
      </div>
      <div className="team__act">
        {member.locked ? null : (
          <Button
            variant="outline"
            disabled={isBusy}
            onClick={onChange}
            /* translators: %s: a user's name. */
            aria-label={sprintf(__('Change role: %s', 'minpin'), member.name)}
          >
            {__('Change role', 'minpin')}
          </Button>
        )}
        <AccountMenu
          member={member}
          isBusy={isBusy}
          onSaved={onSaved}
          extra={[
            { id: 'employee', label: employee ? __('Change the employee…', 'minpin') : __('Link an employee…', 'minpin'), icon: <IconUser size={16} />, onSelect: onLink },
            ...(member.locked ? [] : [{
              id: 'remove', label: __('Remove access…', 'minpin'), icon: <IconUserX size={16} />, destructive: true, dividerBefore: true, onSelect: onRemove,
            }]),
          ]}
        />
      </div>
    </li>
  );
}
