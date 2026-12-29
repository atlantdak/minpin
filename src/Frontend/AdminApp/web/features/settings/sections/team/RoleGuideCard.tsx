// What each role can do, read-only, as the server describes it. A wide card
// draws a table, a narrow one a folded list per role (CSS picks).
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import type { RoleGuide } from '@core/schemas/team.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { IconCheck, IconChevronRight } from '@web/components/ui/Icons';

export function RoleGuideCard({ guide: { roles, groups } }: { guide: RoleGuide }) {
  return (
    <FormSection
      title={__('What each role can do', 'minpin')}
      description={sprintf(/* translators: %s: name of the product. */ __('For reference: these permissions come with %s and can’t be changed here.', 'minpin'), brand().name)}
    >
      <div className="field--full rguide">
        <table className="rguide__table">
          <thead>
            <tr>
              <th scope="col">{__('Permission', 'minpin')}</th>
              {roles.map((role) => <th key={role.key} scope="col">{role.name}</th>)}
            </tr>
          </thead>
          {groups.map((group) => (
            <tbody key={group.key}>
              <tr>
                <th scope="rowgroup" colSpan={roles.length + 1} className="rguide__group">{group.label}</th>
              </tr>
              {group.permissions.map((permission) => (
                <tr key={permission.key}>
                  <th scope="row">
                    {permission.label}
                    {permission.hint ? <small>{permission.hint}</small> : null}
                  </th>
                  {roles.map((role) => (
                    <td key={role.key}>
                      {permission.roles.includes(role.key) ? (
                        <>
                          <IconCheck size={16} />
                          <span className="visually-hidden">{__('Yes', 'minpin')}</span>
                        </>
                      ) : (
                        <>
                          <span aria-hidden="true">–</span>
                          <span className="visually-hidden">{__('No', 'minpin')}</span>
                        </>
                      )}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          ))}
        </table>
        <div className="rguide__list">
          {roles.map((role) => (
            <details key={role.key}>
              <summary>
                <IconChevronRight size={16} />
                <span>
                  <b>{role.name}</b>
                  <small>{role.description}</small>
                </span>
              </summary>
              {groups
                .map((group) => ({ ...group, permissions: group.permissions.filter((p) => p.roles.includes(role.key)) }))
                .filter((group) => group.permissions.length > 0)
                .map((group) => (
                  <div key={group.key}>
                    <h4>{group.label}</h4>
                    <ul>
                      {group.permissions.map((permission) => (
                        <li key={permission.key}>
                          <IconCheck size={16} />
                          <span>
                            {permission.label}
                            {permission.hint ? <small>{permission.hint}</small> : null}
                          </span>
                        </li>
                      ))}
                    </ul>
                  </div>
                ))}
            </details>
          ))}
        </div>
      </div>
    </FormSection>
  );
}
