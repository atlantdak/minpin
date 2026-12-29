import * as React from 'react';
import { DesignField, SegField } from '../fields';
import { EditWordsNote } from './EditWordsNote';
import type { InspectorProps } from './types';

export function TextInspector({ design, email }: InspectorProps) {
  return (
    <>
      <DesignField design={design} name="email_text_color" />
      <DesignField design={design} name="design_text_link_color" />
      <div className="eb-two">
        <SegField design={design} name="design_text_size" />
        <SegField design={design} name="design_text_line_height" />
      </div>
      <DesignField design={design} name="email_body_bg_color" />
      <EditWordsNote email={email} />
    </>
  );
}
