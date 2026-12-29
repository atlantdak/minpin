// "Date and time" (prototype secBooking → dt): the time zone with the local
// time there now, the date and time formats with "Custom…", and a preview of
// today's date and a time range in the draft zone and formats. These three are
// WordPress settings — the card says they apply to the whole site, and says
// once (not at every field) when only an administrator can change them.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { SettingField, SettingOption, SettingSection } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { IconInfo } from '@web/components/ui/Icons';
import { formatPhpDate } from '@core/format/phpDate';
import { SearchSelectField } from '../../fields/SearchSelectField';
import { SelectField } from '../../fields/SelectField';
import { asText } from '../../fields/types';
import { SettingsField } from '../../fields/SettingsField';
import { fieldProps, type FieldContext } from '../../GenericSection';
import { zoneDate, zoneNow } from '../../lib/zoneNow';
import { clock } from './TimeSlotsCard';
import { withBold } from './CurrencyChangeDialog';

const ZONE_KEY = 'timezone';
const DATE_KEY = 'date_format';
const TIME_KEY = 'time_format';

const isOffset = (zone: string): boolean => zone.startsWith('UTC');

/** "Europe/Kyiv" → "Kyiv", "America/Argentina/Buenos_Aires" → "Buenos Aires". */
function cityOf(zone: string): string {
  return zone.slice(zone.lastIndexOf('/') + 1).replace(/_/g, ' ');
}

/** The draft format, or the field's default while the owner has emptied it. */
function formatOf(value: unknown, field: SettingField | undefined, fallback: string): string {
  if (typeof value === 'string' && value.trim() !== '') return value;
  return typeof field?.default === 'string' && field.default !== '' ? field.default : fallback;
}

export interface DateTimeCardProps {
  section: SettingSection;
  ctx: FieldContext;
  /** "Custom…" chosen for a format — owned by the section, reset on Discard and after a save. */
  custom: Record<string, boolean>;
  setCustom: (key: string, open: boolean) => void;
}

export function DateTimeCard({ section, ctx, custom, setCustom }: DateTimeCardProps) {
  const { draft } = ctx;
  const readOnly = section.fields.some((f) => f.read_only);
  // The single card-level read-only note's id — pointed at by every disabled
  // control's aria-describedby instead of each field printing (and being
  // described by) its own note (review fix 8).
  const readOnlyNoteId = `set-h-${section.id}-readonly`;
  const byKey = Object.fromEntries(section.fields.map((f) => [f.key, f]));
  const zone = asText(draft[ZONE_KEY]) || 'UTC';
  const dateFormat = formatOf(draft[DATE_KEY], byKey[DATE_KEY], 'F j, Y');
  const timeFormat = formatOf(draft[TIME_KEY], byKey[TIME_KEY], 'g:i a');

  const now = new Date();
  const here = zoneDate(zone, now);
  const offset = zoneNow(zone, now).offset;

  // Offsets of the listed zones are worked out only for the rows the open list draws, once each.
  const offsets = React.useRef(new Map<string, string>());
  const offsetOf = (id: string): string => {
    let known = offsets.current.get(id);
    if (known === undefined) {
      known = zoneNow(id, now).offset;
      offsets.current.set(id, known);
    }
    return known;
  };

  const zoneItem = (option: SettingOption) => {
    const own = isOffset(option.value);
    const zoneOffset = own ? '' : offsetOf(option.value);
    const aside = own ? option.group : [zoneOffset, option.group].filter(Boolean).join(' · ');
    return (
      <span className="set-opt">
        <span>{own ? option.label : cityOf(option.value)}</span>
        {aside ? <small>{aside}</small> : null}
      </span>
    );
  };

  const zoneHelp = () => {
    const time = formatPhpDate(timeFormat, here);
    const local = offset
      ? /* translators: 1: the time now in the chosen zone, 2: its UTC offset, e.g. UTC+3. */
        sprintf(__('Local time there now: %1$s (%2$s).', 'minpin'), time, offset)
      : /* translators: %s: the time now in the chosen zone. */
        sprintf(__('Local time there now: %s.', 'minpin'), time);
    const tip = isOffset(zone)
      ? __('Tip: pick your city instead — then summer and winter time switch by themselves.', 'minpin')
      : __('Summer and winter time switch by themselves.', 'minpin');
    return `${local} ${tip}`;
  };

  const formatHelp = (key: string): string | null => {
    if (key === DATE_KEY) return __('Letters as in WordPress: d, j, m, n, M, F, Y, D, l.', 'minpin');
    if (key === TIME_KEY) return __('Letters as in WordPress: g, G, h, H, i, a, A.', 'minpin');
    return null;
  };

  return (
    <FormSection titleId={`set-h-${section.id}`} title={section.label} description={section.description ?? undefined}>
      <p className="set-note set-note--info field--full">
        <IconInfo size={16} />
        <span>
          {withBold(
            __(
              '<b>These three apply to the whole WordPress site</b>, not only to bookings — posts, comments and other plugins use them too.',
              'minpin',
            ),
          )}
        </span>
      </p>
      {readOnly ? (
        <p className="field__help set-help field--full" id={readOnlyNoteId}>{__('Only a site administrator can change these.', 'minpin')}</p>
      ) : null}
      {section.fields.map((field) => {
        const props = { ...fieldProps(field, ctx), hideReadOnlyNote: readOnly, readOnlyId: readOnlyNoteId };
        if (field.key === ZONE_KEY && field.type === 'select') {
          const current = field.options.find((o) => o.value === zone);
          const selectedLabel = isOffset(zone) ? (current?.label ?? zone) : `${cityOf(zone)} (${zone})`;
          return (
            <SearchSelectField
              key={field.key}
              {...props}
              field={{
                ...field,
                help: zoneHelp(),
                placeholder: field.placeholder ?? __('Search a city or UTC offset…', 'minpin'),
              }}
              selectedLabel={selectedLabel}
              renderItem={zoneItem}
              full
            />
          );
        }
        if ((field.key === DATE_KEY || field.key === TIME_KEY) && field.type === 'select' && field.allow_custom) {
          const listed = field.options.some((o) => o.value === asText(props.value));
          const open = Boolean(custom[field.key]) || !listed;
          return (
            <SelectField
              key={field.key}
              {...props}
              field={{ ...field, help: open ? formatHelp(field.key) : field.help }}
              customOpen={Boolean(custom[field.key])}
              onCustomOpenChange={(next) => setCustom(field.key, next)}
            />
          );
        }
        return <SettingsField key={field.key} {...props} />;
      })}
      <div className="pv">
        <span className="pv__l">{__('Preview', 'minpin')}</span>
        <span className="pv__big">{formatPhpDate(dateFormat, here)}</span>
        <span className="pv__sm">{`${clock({ time_format: timeFormat }, 15 * 60 + 30)} – ${clock({ time_format: timeFormat }, 16 * 60 + 15)}`}</span>
      </div>
    </FormSection>
  );
}
