import { useOptionalBootPayload } from '@web/providers/BootProvider';

/** The sign beside a money field: the site's own, never a fixed "$". */
export function useCurrencySign(): string {
  const { currencySymbol, currency } = useOptionalBootPayload()?.settingsSummary ?? {};
  return (typeof currencySymbol === 'string' && currencySymbol) || currency || '';
}
