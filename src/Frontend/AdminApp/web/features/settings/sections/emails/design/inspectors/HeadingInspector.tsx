import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { DesignField, SegField } from '../fields';
import { EditWordsNote } from './EditWordsNote';
import type { InspectorProps } from './types';

/** As emails choose the color of words on a band (ContrastColor.php). */
function isLight(color: string): boolean {
  const hex = color.replace('#', '');
  const full = hex.length === 3 ? [...hex].map((digit) => digit + digit).join('') : hex;
  const [red, green, blue] = [0, 2, 4].map((at) => Number.parseInt(full.slice(at, at + 2), 16));
  return (red * 299 + green * 587 + blue * 114) / 1000 > 155;
}

export function HeadingInspector({ design, email }: InspectorProps) {
  const band = design.ctx.draft.design_heading_style === 'band';
  const words = isLight(String(design.ctx.draft.email_base_color))
    ? __('The heading turns dark to stay readable.', 'minpin')
    : __('The heading turns white to stay readable.', 'minpin');
  return (
    <>
      <SegField design={design} name="design_heading_style" />
      <DesignField
        design={design}
        name="email_base_color"
        label={band ? __('Band color', 'minpin') : __('Accent color', 'minpin')}
        help={band ? words : undefined}
      />
      <SegField design={design} name="design_heading_align" icons />
      <div className="eb-two">
        <SegField design={design} name="design_heading_size" />
        <SegField design={design} name="design_heading_padding" />
      </div>
      <EditWordsNote email={email} />
    </>
  );
}
