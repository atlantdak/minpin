import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { IconInfo } from '@web/components/ui/Icons';
import { ChangedDot } from '../../../../fields/FieldShell';
import { fieldProps } from '../../../../GenericSection';
import { DesignField, DesignNote, SegField } from '../fields';
import type { InspectorProps } from './types';

const ROWS = 'design_details_rows';

/** In the order the card shows them (EmailDesign::DETAILS_ROWS). */
function rowLabels(): [string, string][] {
  return [
    ['service', __('Service', 'minpin')],
    ['when', __('Date and time', 'minpin')],
    ['employee', __('Staff member', 'minpin')],
    ['location', __('Location', 'minpin')],
    ['price', __('Price', 'minpin')],
  ];
}

export function DetailsInspector({ design }: InspectorProps) {
  const { ctx, fields } = design;
  const asCard = ctx.draft.design_details_layout === 'card';
  const rows = ctx.draft[ROWS] as string[];
  const labels = rowLabels();
  const labelId = `${ctx.idPrefix}-${ROWS}-label`;
  return (
    <>
      <SegField design={design} name="design_details_layout" />
      {asCard && fields[ROWS] ? (
        <div className="field set-field">
          <span className="field__label set-field__label" id={labelId}>
            {__('Show', 'minpin')}
            {fieldProps(fields[ROWS], ctx).changed ? <ChangedDot /> : null}
          </span>
          <div className="eb-checks" role="group" id={`${ctx.idPrefix}-${ROWS}`} aria-labelledby={labelId} tabIndex={-1}>
            {labels.map(([row, label]) => (
              <label key={row} className="eb-check">
                <input
                  type="checkbox"
                  checked={rows.includes(row)}
                  onChange={(e) => {
                    const on = (e.target as HTMLInputElement).checked;
                    design.set({ [ROWS]: labels.map(([id]) => id).filter((id) => (id === row ? on : rows.includes(id))) });
                  }}
                />
                {label}
              </label>
            ))}
          </div>
        </div>
      ) : null}
      {asCard ? (
        <DesignField design={design} name="design_details_tint" />
      ) : (
        <DesignNote icon={<IconInfo size={16} />}>
          {__('One sentence for each service: what, with whom, when and where.', 'minpin')}
        </DesignNote>
      )}
    </>
  );
}
