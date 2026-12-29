// "Time slots" (prototype secBooking → slots): the step as presets with
// "Other…" for own minutes, the start of free periods with a live hint, and
// the start times customers will see with the draft step and time format.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { SettingField, SettingSection, SettingsValues } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { formatPhpDate } from '@core/format/phpDate';
import { FieldShell, controlAria, fieldIds } from '../../fields/FieldShell';
import { asText } from '../../fields/types';
import { GenericField, fieldProps, type FieldContext } from '../../GenericSection';
import { ChoiceField } from './ChoiceField';

const STEP_KEY = 'default_time_step';
const ALIGN_KEY = 'time_step_alignment';
const STEP_PRESETS = [5, 10, 15, 20, 30, 45, 60];
const OTHER = 'other';
const WHOLE = /^-?\d+$/;

/** The example day's times: 9:00, 9:15 and 10:00 in the draft time format. */
export function clock(values: SettingsValues, minutes: number): string {
  const format = typeof values.time_format === 'string' && values.time_format.trim() !== '' ? values.time_format : 'g:i a';
  return formatPhpDate(format, {
    year: 2026,
    month: 9,
    day: 18,
    weekday: 5,
    hour: Math.floor(minutes / 60) % 24,
    minute: minutes % 60,
  });
}

function times(values: SettingsValues, start: number, step: number, count: number): string[] {
  const out: string[] = [];
  for (let i = 0; i < count; i++) out.push(clock(values, start + i * step));
  return out;
}

/** The draft step as a usable number of minutes (30 while the typed value is not one). */
function stepOf(values: SettingsValues): number {
  const step = values[STEP_KEY];
  return typeof step === 'number' && step >= 1 ? step : 30;
}

interface StepFieldProps {
  field: SettingField;
  ctx: FieldContext;
  other: boolean;
  setOther: (open: boolean) => void;
}

function StepField({ field, ctx, other, setOther }: StepFieldProps) {
  const { value, onChange, onBlur, error, changed, idPrefix } = fieldProps(field, ctx);
  const ids = fieldIds(idPrefix, field.key);
  const custom = other || typeof value !== 'number' || !STEP_PRESETS.includes(value);
  const minutesRef = React.useRef<HTMLInputElement>(null);
  const focusMinutes = React.useRef(false);

  React.useEffect(() => {
    if (custom && focusMinutes.current) {
      focusMinutes.current = false;
      minutesRef.current?.focus();
    }
  }, [custom]);

  return (
    <FieldShell field={field} ids={ids} changed={changed} error={error}>
      <span className="set-row2">
        <select
          id={ids.control}
          className={error && !custom ? 'bk-select bk-input--error' : 'bk-select'}
          value={custom ? OTHER : String(value)}
          disabled={field.read_only}
          {...controlAria(ids, field, custom ? null : error)}
          onChange={(e) => {
            const next = (e.target as HTMLSelectElement).value;
            if (next === OTHER) {
              focusMinutes.current = true;
              setOther(true);
              return;
            }
            setOther(false);
            onChange(Number(next));
          }}
          onBlur={onBlur}
        >
          {STEP_PRESETS.map((minutes) => (
            <option key={minutes} value={String(minutes)}>
              {sprintf(/* translators: %d: a number of minutes. */ __('%d minutes', 'minpin'), minutes)}
            </option>
          ))}
          <option value={OTHER}>{__('Other…', 'minpin')}</option>
        </select>
        {custom ? (
          <span className="set-affix">
            <input
              ref={minutesRef}
              type="text"
              inputMode="numeric"
              className={error ? 'bk-input bk-input--error' : 'bk-input'}
              value={asText(value)}
              disabled={field.read_only}
              aria-label={__('Minutes', 'minpin')}
              {...controlAria(ids, field, error)}
              onChange={(e) => {
                const text = (e.target as HTMLInputElement).value.trim();
                onChange(WHOLE.test(text) ? Number.parseInt(text, 10) : (e.target as HTMLInputElement).value);
              }}
              onBlur={onBlur}
            />
            {field.unit ? <span className="set-affix__s">{field.unit}</span> : null}
          </span>
        ) : null}
      </span>
    </FieldShell>
  );
}

export interface TimeSlotsCardProps {
  section: SettingSection;
  ctx: FieldContext;
  /** "Other…" chosen for the step — owned by the section, reset on Discard and after a save. */
  stepOther: boolean;
  setStepOther: (open: boolean) => void;
}

export function TimeSlotsCard({ section, ctx, stepOther, setStepOther }: TimeSlotsCardProps) {
  const { draft } = ctx;
  const step = stepOf(draft);
  const example = 9 * 60 + 15;
  const alignStart = draft[ALIGN_KEY] === 'hour' ? Math.ceil(example / 60) * 60 : example;
  const hint = sprintf(
    /* translators: 1: an example start of working hours, 2: the first free start times, comma-separated. */
    __('Free from %1$s: %2$s…', 'minpin'),
    clock(draft, example),
    times(draft, alignStart, step, 4).join(', '),
  );

  return (
    <FormSection titleId={`set-h-${section.id}`} title={section.label} description={section.description ?? undefined}>
      {section.fields.map((field) => {
        if (field.key === STEP_KEY) {
          return <StepField key={field.key} field={field} ctx={ctx} other={stepOther} setOther={setStepOther} />;
        }
        if (field.key === ALIGN_KEY) {
          return (
            <ChoiceField
              key={field.key}
              {...fieldProps({ ...field, help: hint }, ctx)}
              choices={field.options.map((o) => ({ value: o.value, label: o.label }))}
            />
          );
        }
        return <GenericField key={field.key} field={field} ctx={ctx} />;
      })}
      <div className="pv">
        <span className="pv__l">{__('Customers will see', 'minpin')}</span>
        <span className="slotline">
          {times(draft, 9 * 60, step, 5).map((t, i) => (
            <span key={i}>{t}</span>
          ))}
          <span>…</span>
        </span>
      </div>
    </FormSection>
  );
}
