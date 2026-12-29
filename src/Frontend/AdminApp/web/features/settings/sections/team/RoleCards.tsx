// The roles of the staff, one to choose, each with a line on what it gives.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { GuideRole } from '@core/schemas/team.schema';
import { ADMINISTRATOR } from './teamText';

export interface RoleCardsProps {
  roles: GuideRole[];
  value: string;
  disabled: boolean;
  onChange: (role: string) => void;
}

export function RoleCards({ roles, value, disabled, onChange }: RoleCardsProps) {
  return (
    <fieldset className="team-form__roles" disabled={disabled}>
      <legend className="field__label">{__('Role', 'minpin')}</legend>
      <div className="rcards">
        {roles.filter(({ key }) => key !== ADMINISTRATOR).map(({ key, name, description, assignable }) => (
          <label key={key} className="rcard">
            <input
              type="radio"
              name="team-role"
              value={key}
              checked={value === key}
              disabled={!assignable}
              onChange={() => onChange(key)}
            />
            <span className="rcard__dot" aria-hidden="true" />
            <span className="rcard__txt">
              <b>{name}</b>
              <small>{description}</small>
            </span>
          </label>
        ))}
      </div>
    </fieldset>
  );
}
