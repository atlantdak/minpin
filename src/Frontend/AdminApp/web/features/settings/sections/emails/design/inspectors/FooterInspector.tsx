import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { FieldShell, controlAria, fieldIds } from '../../../../fields/FieldShell';
import { fieldProps } from '../../../../GenericSection';
import { useTextInsertion } from '../../lib/useTextInsertion';
import { DesignField, SegField } from '../fields';
import { FOOTER_TAGS } from '../footerText';
import type { Design } from '../useDesign';
import type { InspectorProps } from './types';

export function FooterInspector({ design }: InspectorProps) {
  return (
    <>
      <FooterText design={design} />
      <DesignField design={design} name="design_footer_color" />
      <SegField design={design} name="design_footer_align" icons />
      <SegField design={design} name="design_footer_placement" />
    </>
  );
}

function FooterText({ design: { ctx, fields } }: { design: Design }) {
  const field = fields.email_footer_text;
  const { value, onChange, onBlur, error, changed, idPrefix } = fieldProps(field, ctx);
  const ids = fieldIds(idPrefix, field.key);
  const text = String(value ?? '');

  const control = React.useRef<HTMLTextAreaElement>(null);
  const { insert, remember } = useTextInsertion(control, text, onChange);

  const shown = { ...field, help: __('Add your address or phone if you like.', 'minpin') };
  return (
    <FieldShell field={shown} ids={ids} changed={changed} error={error}>
      <textarea
        ref={control}
        id={ids.control}
        rows={3}
        className={error ? 'bk-textarea bk-input--error' : 'bk-textarea'}
        value={text}
        maxLength={field.max_length ?? undefined}
        disabled={field.read_only}
        {...controlAria(ids, shown, error)}
        onChange={(e) => onChange((e.target as HTMLTextAreaElement).value)}
        onBlur={() => {
          remember();
          onBlur?.();
        }}
      />
      <span className="eb-toks">
        <span>{__('Insert:', 'minpin')}</span>
        {FOOTER_TAGS.map((tag) => (
          <button
            key={tag}
            type="button"
            className="set-linkb em-tok"
            /* translators: %s: a placeholder, e.g. {site_title}. */
            aria-label={sprintf(__('Insert %s', 'minpin'), `{${tag}}`)}
            onClick={() => insert(`{${tag}}`)}
          >
            {`{${tag}}`}
          </button>
        ))}
      </span>
    </FieldShell>
  );
}
