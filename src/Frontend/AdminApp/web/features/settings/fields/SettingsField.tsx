// One settings field drawn by its REST descriptor type.
import * as React from 'react';
import { ToggleField } from './ToggleField';
import { NumberField } from './NumberField';
import { TextField } from './TextField';
import { ColorField } from './ColorField';
import { TextareaField } from './TextareaField';
import { SelectField } from './SelectField';
import { SearchSelectField } from './SearchSelectField';
import { RadioCardsField } from './RadioCardsField';
import { ListField } from './ListField';
import { ImageField } from './ImageField';
import { ChecklistField } from './ChecklistField';
import { ItemsField } from './ItemsField';
import { SecretField } from './SecretField';
import type { SettingsFieldAllProps } from './types';

export function SettingsField(props: SettingsFieldAllProps) {
  if (props.field.secret) return <SecretField {...props} />;
  switch (props.field.type) {
    case 'toggle':
      return <ToggleField {...props} />;
    case 'number':
      return <NumberField {...props} />;
    case 'text':
    case 'email':
    case 'url':
      return <TextField {...props} />;
    case 'color':
      return <ColorField {...props} />;
    case 'textarea':
      return <TextareaField {...props} />;
    case 'select':
      return props.field.searchable ? <SearchSelectField {...props} /> : <SelectField {...props} />;
    case 'radio':
      return <RadioCardsField {...props} />;
    case 'list':
      return <ListField {...props} />;
    case 'image':
      return <ImageField {...props} />;
    case 'checklist':
      return <ChecklistField {...props} />;
    case 'items':
      return <ItemsField {...props} />;
    default:
      return null;
  }
}
