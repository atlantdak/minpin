// Subject or heading of an email: one line with a menu of placeholders.
import * as React from 'react';
import type { EmailCatalog, EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingField } from '@core/schemas/settings.schema';
import { Button } from '@web/components/ui/Button';
import { IconBraces } from '@web/components/ui/Icons';
import { FieldShell, controlAria, fieldIds } from '../../fields/FieldShell';
import type { TextPart } from './emailStatus';
import { useTextInsertion } from './lib/useTextInsertion';
import { PlaceholderMenu } from './PlaceholderMenu';

export interface EmailTextProps {
  field: SettingField;
  /** The text as the field shows it (the standard one while there is no own). */
  text: string;
  onChange: (text: string) => void;
  onBlur: () => void;
  error: string | null;
  changed: boolean;
  idPrefix: string;
  email: EmailCatalogItem;
  catalog: EmailCatalog;
}

export function EmailLineField({
  part,
  insertLabel,
  field,
  text,
  onChange,
  onBlur,
  error,
  changed,
  idPrefix,
  email,
  catalog,
}: EmailTextProps & { part: TextPart; insertLabel: string }) {
  const ids = fieldIds(idPrefix, field.key);
  const control = React.useRef<HTMLInputElement>(null);
  const { insert, remember } = useTextInsertion(control, text, onChange);
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error} full>
      <div className="em-line">
        <input
          ref={control}
          id={ids.control}
          type="text"
          className={error ? 'bk-input bk-input--error' : 'bk-input'}
          value={text}
          maxLength={field.max_length ?? undefined}
          disabled={field.read_only}
          {...controlAria(ids, field, error)}
          onChange={(e) => onChange((e.target as HTMLInputElement).value)}
          onBlur={() => {
            remember();
            onBlur();
          }}
        />
        <PlaceholderMenu
          email={email}
          catalog={catalog}
          part={part}
          trigger={
            <Button variant="outline" size="sm" iconOnly disabled={field.read_only} aria-label={insertLabel} title={insertLabel}>
              <IconBraces size={16} />
            </Button>
          }
          onPick={(placeholder) => insert(`{${placeholder.tag}}`)}
        />
      </div>
    </FieldShell>
  );
}
