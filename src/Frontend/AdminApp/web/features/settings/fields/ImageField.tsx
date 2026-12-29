// A picture from the Media Library; the setting keeps its id, 0 without one.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useMediaPicker, usePicture } from '@web/components/media/useMediaPicker';
import { Button } from '@web/components/ui/Button';
import { FieldShell, fieldIds, controlAria } from './FieldShell';
import type { SettingsFieldProps } from './types';

export function ImageField({ field, value, onChange, error, changed, idPrefix, hideReadOnlyNote }: SettingsFieldProps) {
  const ids = fieldIds(idPrefix, field.key);
  const id = Number(value) || 0;
  const picture = usePicture(id);
  const [refused, setRefused] = React.useState<string | null>(null);
  const picker = useMediaPicker({
    title: field.label,
    button: __('Use this picture', 'minpin'),
    onPick: (picked) => {
      setRefused(null);
      onChange(picked.id);
    },
    onError: setRefused,
  });
  const shown = refused ?? error;
  const disabled = field.read_only || !picker.available;

  return (
    <FieldShell field={field} ids={ids} changed={changed} error={shown} hideReadOnlyNote={hideReadOnlyNote} labelMode="heading" full>
      <div className="set-image" role="group" aria-labelledby={ids.label}>
        {id > 0 ? (
          <span className="set-image__pic">
            {picture ? (
              <img src={picture.url} alt={picture.name} />
            ) : (
              sprintf(/* translators: %d: number of a file in the Media Library. */ __('Picture #%d', 'minpin'), id)
            )}
          </span>
        ) : null}
        <span className="set-image__act">
          <Button id={ids.control} variant="outline" disabled={disabled} {...controlAria(ids, field, shown)} onClick={() => picker.open(id)}>
            {id > 0 ? __('Replace', 'minpin') : __('Choose from Media Library', 'minpin')}
          </Button>
          {id > 0 ? (
            <Button
              variant="ghost"
              disabled={field.read_only}
              onClick={() => {
                setRefused(null);
                onChange(0);
                // This button goes away with the picture.
                document.getElementById(ids.control)?.focus();
              }}
            >
              {__('Remove', 'minpin')}
            </Button>
          ) : null}
        </span>
      </div>
      {picker.available ? null : (
        <p className="field__help set-help">{__('Your account can’t upload files. Ask a site administrator to choose the picture.', 'minpin')}</p>
      )}
    </FieldShell>
  );
}
