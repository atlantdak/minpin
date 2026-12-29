// The controls of the email design: a few choices side by side, and a size
// with a slider. The rest are the usual settings fields.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { SettingField } from '@core/schemas/settings.schema';
import { FieldShell, controlAria, fieldIds } from '../../../fields/FieldShell';
import { SettingsField } from '../../../fields/SettingsField';
import { asText } from '../../../fields/types';
import { fieldProps } from '../../../GenericSection';
import { Segmented } from '../Segmented';
import { IconAlignCenter, IconAlignLeft, IconAlignRight } from './designIcons';
import type { Design } from './useDesign';

export interface DesignFieldProps {
  design: Design;
  /** Key of the setting. */
  name: string;
  label?: string;
  help?: string;
}

/** The setting with another label or help, or null when the server has none. */
function described({ design, name, label, help }: DesignFieldProps): SettingField | null {
  const field = design.fields[name];
  return field ? { ...field, label: label ?? field.label, help: help ?? field.help } : null;
}

/** The usual field of the setting's type. */
export function DesignField(props: DesignFieldProps) {
  const field = described(props);
  return field ? <SettingsField {...fieldProps(field, props.design.ctx)} /> : null;
}

const ALIGN_ICONS: Record<string, React.ReactNode> = {
  left: <IconAlignLeft />,
  center: <IconAlignCenter />,
  right: <IconAlignRight />,
};

export interface SegFieldProps extends DesignFieldProps {
  /** Draw the sides (left, center, right) as icons. */
  icons?: boolean;
}

/** One of the options of a select, or one of the few numbers a setting takes. */
export function SegField(props: SegFieldProps) {
  const { design, name, icons = false } = props;
  const field = described(props);
  if (!field) return null;
  const state = fieldProps(field, design.ctx);
  const ids = fieldIds(state.idPrefix, name);
  const isNumber = field.type === 'number';
  const min = field.min ?? 0;
  const options = isNumber
    ? Array.from({ length: (field.max ?? min) - min + 1 }, (_, i) => ({ value: String(min + i), label: String(min + i) }))
    : field.options.map(({ value, label }) => ({ value, label, icon: icons ? ALIGN_ICONS[value] : undefined }));
  return (
    <FieldShell field={field} ids={ids} changed={state.changed} error={state.error} labelMode="heading">
      <Segmented
        id={ids.control}
        name={ids.control}
        labelledBy={ids.label}
        block
        iconsOnly={icons}
        options={options}
        value={asText(state.value)}
        disabled={field.read_only}
        onChange={(value) => state.onChange(isNumber ? Number(value) : value)}
      />
    </FieldShell>
  );
}

/** A size in pixels: a slider and the number itself. */
export function RangeField(props: DesignFieldProps) {
  const field = described(props);
  if (!field) return null;
  const { value, onChange, onBlur, error, changed, idPrefix } = fieldProps(field, props.design.ctx);
  const ids = fieldIds(idPrefix, field.key);
  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error}>
      <span className="eb-range">
        <input
          type="range"
          min={field.min ?? 0}
          max={field.max ?? 100}
          value={typeof value === 'number' ? value : (field.min ?? 0)}
          disabled={field.read_only}
          /* translators: %s: the name of a size, e.g. "Width". */
          aria-label={sprintf(__('%s, slider', 'minpin'), field.label)}
          aria-valuetext={`${asText(value)} px`}
          onInput={(e) => onChange(Number((e.target as HTMLInputElement).value))}
          onBlur={onBlur}
        />
        <span className="set-affix">
          <input
            id={ids.control}
            type="text"
            inputMode="numeric"
            className={error ? 'bk-input bk-input--error' : 'bk-input'}
            value={asText(value)}
            disabled={field.read_only}
            {...controlAria(ids, field, error)}
            onChange={(e) => {
              const text = (e.target as HTMLInputElement).value.trim();
              onChange(/^\d+$/.test(text) ? Number(text) : text);
            }}
            onBlur={onBlur}
          />
          <span className="set-affix__s">{field.unit ?? 'px'}</span>
        </span>
      </span>
    </FieldShell>
  );
}

/** A quiet remark under the fields. */
export function DesignNote({ icon, tone = 'muted', children }: { icon: React.ReactNode; tone?: 'muted' | 'warn'; children: React.ReactNode }) {
  return (
    <p className={`set-note set-note--${tone}`}>
      {icon}
      <span>{children}</span>
    </p>
  );
}
