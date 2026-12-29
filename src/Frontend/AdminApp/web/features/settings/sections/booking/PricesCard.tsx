// "Prices" (prototype secBooking → prices): the currency with search
// ("USD — US Dollar ($)"), the symbol position, the separators and the
// decimals — each choice with an example — and a preview of a price in the
// draft format, with the first published service as a real example.
import * as React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { SettingOption, SettingSection, SettingsGroupSchema } from '@core/schemas/settings.schema';
import { FormSection } from '@web/components/patterns/FormSection';
import { formatMoney } from '@core/format/money';
import { useServices } from '@core/queries/useServices';
import { useRestClient } from '@web/providers/RestClientProvider';
import { SearchSelectField } from '../../fields/SearchSelectField';
import { GenericField, fieldProps, type FieldContext } from '../../GenericSection';
import { ChoiceField, numberRange, type Choice } from './ChoiceField';
import { currencyInfo, moneyFormatOf } from './currencyNames';

function CurrencyItem({ option }: { option: SettingOption }) {
  return (
    <span className="set-opt">
      <span className="cbx__sym">{option.description || option.value}</span>
      <span>{option.label}</span>
      <small>{option.value}</small>
    </span>
  );
}

/** The first published service as "Haircut · $35.00", or nothing. */
function ServiceExample({ format }: { format: ReturnType<typeof moneyFormatOf> }) {
  const client = useRestClient();
  const services = useServices(client, { per_page: 20 });
  const service = services.data?.items.find((s) => s.status === 'published');
  if (!service) return null;
  return <span className="pv__sm">{`${service.name} · ${formatMoney(service.price, format)}`}</span>;
}

export interface PricesCardProps {
  section: SettingSection;
  group: SettingsGroupSchema;
  ctx: FieldContext;
  /** Existing bookings, or null when unknown (no right to read them, or not loaded). */
  bookingCount: number | null;
}

export function PricesCard({ section, group, ctx, bookingCount }: PricesCardProps) {
  const { base, draft } = ctx;
  const format = moneyFormatOf(group, draft);
  const labelled = (label: string, example: string) => `${label} — ${example}`;

  const choicesOf = (key: string, options: SettingOption[]): Choice[] => {
    switch (key) {
      case 'currency_position':
        return options.map((o) => ({ value: o.value, label: labelled(o.label, formatMoney(99, { ...format, position: o.value })) }));
      case 'thousand_separator':
        return options.map((o) => ({ value: o.value, label: labelled(o.label, formatMoney(1234, { decimals: 0, thousandSeparator: o.value })) }));
      case 'decimal_separator':
        return options.map((o) => ({ value: o.value, label: labelled(o.label, formatMoney(0.5, { decimals: 2, decimalSeparator: o.value })) }));
      default:
        return options.map((o) => ({ value: o.value, label: o.label }));
    }
  };

  return (
    <FormSection titleId={`set-h-${section.id}`} title={section.label} description={section.description ?? undefined}>
      {section.fields.map((field) => {
        const props = fieldProps(field, ctx);
        if (field.key === 'currency') {
          const code = typeof draft.currency === 'string' ? draft.currency : '';
          const info = currencyInfo(group, code);
          const before = typeof base.currency === 'string' ? base.currency : '';
          const warning =
            bookingCount !== null && bookingCount > 0
              ? sprintf(
                  /* translators: 1: number of existing bookings, 2: the currency code they were made in. */
                  _n(
                    'Your %1$d existing booking stays in %2$s — its amount is not converted.',
                    'Your %1$d existing bookings stay in %2$s — their amounts are not converted.',
                    bookingCount,
                    'minpin',
                  ),
                  bookingCount,
                  before,
                )
              : field.change_warning;
          return (
            <SearchSelectField
              key={field.key}
              {...props}
              field={{ ...field, change_warning: warning, placeholder: field.placeholder ?? __('Search currency…', 'minpin') }}
              selectedLabel={`${info.code} — ${info.name} (${info.symbol})`}
              renderItem={(option) => <CurrencyItem option={option} />}
              full
            />
          );
        }
        if (field.key === 'number_of_decimals') {
          const choices = numberRange(field, draft[field.key]).map((n) => ({
            value: String(n),
            label: labelled(
              String(n),
              formatMoney(1234.5, { decimals: n, thousandSeparator: '', decimalSeparator: format.decimalSeparator }),
            ),
          }));
          return <ChoiceField key={field.key} {...props} choices={choices} />;
        }
        if (field.type === 'select' && !field.searchable && !field.allow_custom) {
          return <ChoiceField key={field.key} {...props} choices={choicesOf(field.key, field.options)} />;
        }
        return <GenericField key={field.key} field={field} ctx={ctx} />;
      })}
      <div className="pv">
        <span className="pv__l">{__('Preview', 'minpin')}</span>
        <span className="pv__big">{formatMoney(1234.5, format)}</span>
        <ServiceExample format={format} />
      </div>
    </FormSection>
  );
}
