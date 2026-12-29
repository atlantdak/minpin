import { formatMoney } from '@core/format/money';
import { useOptionalBootPayload } from '@web/providers/BootProvider';

interface Props {
  amount: string;
  currency: string;
  locale?: string;
}

/**
 * The formatter behind MoneyDisplay, as a plain string — for money inside a sentence
 * ("Paid $40.00 by Cash…", a toast, a button label), where a component cannot be
 * interpolated into a translated string.
 */
export function useMoneyFormatter(locale?: string): (amount: string, currency: string) => string {
  const boot = useOptionalBootPayload();
  const settings = boot?.settingsSummary ?? {};
  const resolvedLocale = locale ?? boot?.env?.localeBcp47 ?? 'en-US';
  const symbol = typeof settings.currencySymbol === 'string' ? settings.currencySymbol : '';

  return (amount, currency) => {
    const matchesSiteCurrency = !settings.currency || currency === settings.currency;
    return symbol !== '' && matchesSiteCurrency
      ? formatMoney(amount, {
          symbol,
          position: typeof settings.currencyPosition === 'string' ? settings.currencyPosition : 'before',
          decimals: typeof settings.decimals === 'number' ? settings.decimals : 2,
          decimalSeparator: typeof settings.decimalSeparator === 'string' ? settings.decimalSeparator : '.',
          thousandSeparator: typeof settings.thousandSeparator === 'string' ? settings.thousandSeparator : ',',
        })
      : new Intl.NumberFormat(resolvedLocale, { style: 'currency', currency }).format(Number(amount));
  };
}

/**
 * Renders a monetary amount. When the admin boot payload is available, the amount
 * is formatted with the *configured* currency symbol/position/separators (matching
 * the PHP-side formatting) for the site currency. For a different currency, or when
 * rendered outside a BootProvider, it falls back to Intl.NumberFormat. The aria-label
 * always uses Intl's spelled-out currency name for accessibility.
 */
export function MoneyDisplay({ amount, currency, locale }: Props) {
  const boot = useOptionalBootPayload();
  const resolvedLocale = locale ?? boot?.env?.localeBcp47 ?? 'en-US';
  const numeric = Number(amount);
  const formatted = useMoneyFormatter(locale)(amount, currency);

  const accessibleLabel = new Intl.NumberFormat(resolvedLocale, {
    style: 'currency',
    currency,
    currencyDisplay: 'name',
  }).format(numeric);

  return (
    <span className="minpin-money" aria-label={accessibleLabel}>
      {formatted}
    </span>
  );
}
