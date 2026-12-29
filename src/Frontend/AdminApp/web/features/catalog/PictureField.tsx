// A picture of a catalogue record, kept as its address. Chosen from the Media Library.
import React, { useState } from 'react';
import { Controller, type Control, type FieldPath, type FieldValues } from 'react-hook-form';
import { __ } from '@wordpress/i18n';
import { Button } from '@web/components/ui/Button';
import { useMediaPicker } from '@web/components/media/useMediaPicker';
import { fieldId, GroupField } from './fields';

interface Props<T extends FieldValues> {
  control: Control<T>;
  name: FieldPath<T>;
  label: string;
  help: string;
  round?: boolean;
}

export function PictureField<T extends FieldValues>({ control, name, label, help, round }: Props<T>) {
  return (
    <Controller control={control} name={name} render={({ field }) => (
      <Picture name={name} label={label} help={help} round={round} value={String(field.value ?? '')} onChange={field.onChange} />
    )} />
  );
}

function Picture({ name, label, help, round, value, onChange }: {
  name: string; label: string; help: string; round?: boolean; value: string; onChange: (url: string) => void;
}) {
  const [error, setError] = useState<string | null>(null);
  const id = `${fieldId(name)}-choose`;
  const set = (url: string) => { setError(null); onChange(url); };
  const picker = useMediaPicker({ title: label, button: __('Use this picture', 'minpin'), onPick: (p) => set(p.url), onError: setError });
  return (
    <GroupField name={name} label={label} help={picker.available ? help : __('Your account can’t upload files. Ask a site administrator to choose the picture.', 'minpin')}>
      <div className="cat-picture">
        {value !== '' && <img className={`cat-picture__img${round ? ' cat-picture__img--round' : ''}`} src={value} alt="" />}
        <Button id={id} variant="outline" disabled={!picker.available} onClick={() => picker.open()}>
          {value ? __('Replace', 'minpin') : __('Choose from Media Library', 'minpin')}
        </Button>
        {value !== '' && (
          <Button
            variant="ghost"
            aria-label={`${__('Remove', 'minpin')}: ${label}`}
            onClick={() => {
              set('');
              // This button goes away with the picture.
              document.getElementById(id)?.focus();
            }}
          >
            {__('Remove', 'minpin')}
          </Button>
        )}
      </div>
      {error && <span className="field__error" role="alert">{error}</span>}
    </GroupField>
  );
}
