import * as React from 'react';
import { DesignField, SegField } from '../fields';
import type { InspectorProps } from './types';

export function DividerInspector({ design }: InspectorProps) {
  return (
    <>
      <DesignField design={design} name="design_divider_color" />
      <SegField design={design} name="design_divider_thickness" />
      <SegField design={design} name="design_divider_space" />
    </>
  );
}
