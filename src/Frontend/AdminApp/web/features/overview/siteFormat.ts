// siteFormat.ts — Overview dates in the site's language and time zone, not the browser's.
// An en_US site viewed from a Russian-locale browser in another zone used to read
// "21 сент." with times shifted to the viewer's clock.
import { useOptionalBootPayload } from '@web/providers/BootProvider';

export interface SiteFormat {
  locale: string;
  timeZone: string;
}

export function useSiteFormat(): SiteFormat {
  const boot = useOptionalBootPayload();
  return {
    locale: boot?.env.localeBcp47 ?? 'en-US',
    timeZone: boot?.env.timezone || 'UTC',
  };
}

/** Intl throws on an unknown zone (e.g. a raw "+03:00" offset); fall back to UTC then. */
export function safeTimeZone(timeZone: string): string {
  try {
    new Intl.DateTimeFormat('en-US', { timeZone });
    return timeZone;
  } catch {
    return 'UTC';
  }
}
