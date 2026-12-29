// Currency name and symbol from the Booking description: the server sends the
// plain name as the option label ("US Dollar") and the symbol as its
// description ("$"); the screen puts them together ("USD — US Dollar ($)").
// Also the money format of a set of Booking values, for the live examples.
import type { SettingsGroupSchema, SettingsValues } from '@core/schemas/settings.schema';
import { fieldsOf } from '@core/schemas/settings.schema';
import type { MoneyFormatOptions } from '@core/format/money';

export interface CurrencyInfo {
  code: string;
  name: string;
  symbol: string;
}

export function currencyInfo(group: SettingsGroupSchema, code: string): CurrencyInfo {
  const option = fieldsOf(group).currency?.options.find((o) => o.value === code);
  return { code, name: option?.label ?? code, symbol: option?.description || code };
}

const text = (value: SettingsValues[string] | undefined, fallback: string): string =>
  typeof value === 'string' ? value : fallback;

/** How money looks with these Booking values (a draft or the saved ones). */
export function moneyFormatOf(group: SettingsGroupSchema, values: SettingsValues): MoneyFormatOptions {
  const decimals = values.number_of_decimals;
  return {
    symbol: currencyInfo(group, text(values.currency, '')).symbol,
    position: text(values.currency_position, 'before'),
    decimals: typeof decimals === 'number' ? decimals : 2,
    decimalSeparator: text(values.decimal_separator, '.'),
    thousandSeparator: text(values.thousand_separator, ','),
  };
}
