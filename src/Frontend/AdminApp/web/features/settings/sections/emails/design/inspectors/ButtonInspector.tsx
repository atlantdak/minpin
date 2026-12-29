import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { Link } from '@web/router/Link';
import { IconAlertTriangle, IconInfo } from '@web/components/ui/Icons';
import { DesignField, DesignNote, RangeField, SegField } from '../fields';
import type { InspectorProps } from './types';

export function ButtonInspector({ design }: InspectorProps) {
  /* translators: %s: a link with the text "Booking settings". */
  const [before, after = ''] = __('Customers can’t cancel online now, so emails have no button. Turn it on in %s.', 'minpin').split('%s');
  return (
    <>
      {design.catalog.online_cancel ? null : (
        <DesignNote tone="warn" icon={<IconAlertTriangle size={16} />}>
          {before}
          <Link to={{ tab: 'booking', params: {} }} className="em-inline-link">
            {__('Booking settings', 'minpin')}
          </Link>
          {after}
        </DesignNote>
      )}
      <DesignField
        design={design}
        name="design_button_label"
        label={__('Button words', 'minpin')}
        help={__('Opens the customer’s booking page, where they can cancel.', 'minpin')}
      />
      <SegField design={design} name="design_button_style" />
      <DesignField design={design} name="design_button_color" />
      <RangeField design={design} name="design_button_radius" />
      <div className="eb-two">
        <SegField design={design} name="design_button_width" />
        <SegField design={design} name="design_button_align" icons />
      </div>
      <DesignNote icon={<IconInfo size={16} />}>
        {__('Not shown in “Booking cancelled”, in emails to you, or when online cancelling is off. On phones it fills the width.', 'minpin')}
      </DesignNote>
    </>
  );
}
