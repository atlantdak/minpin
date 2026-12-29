// One entry typed into "Trusted proxies": an IPv4/IPv6 address or range.
// The server (DeveloperSettingsHandler::CIDR_PATTERN) wants a mask, so a
// single address gets /32 (IPv4) or /128 (IPv6).
import { __, sprintf } from '@wordpress/i18n';

const IPV4_RE = /^((25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\.){3}(25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)$/;

export type ProxyEntryResult = { ok: true; value: string } | { ok: false; error: string };

export function normalizeProxyEntry(raw: string): ProxyEntryResult {
  const text = raw.trim();
  if (text === '') return { ok: false, error: __('Type an address first.', 'minpin') };

  const invalid = (): ProxyEntryResult => ({
    ok: false,
    /* translators: %s: what the owner typed. */
    error: sprintf(__('“%s” isn’t an IP address or range. Examples: 203.0.113.10 or 203.0.113.0/24.', 'minpin'), raw),
  });

  const parts = text.split('/');
  if (parts.length > 2) return invalid();
  const [ip, bits] = parts;
  const v4 = IPV4_RE.test(ip);
  const v6 = !v4 && ip.includes(':') && /^[0-9a-f:]+$/i.test(ip)
    && ip.split('::').length <= 2 && ip.split(':').length <= 8;
  if (!v4 && !v6) return invalid();

  if (bits === undefined) return { ok: true, value: `${ip}/${v4 ? 32 : 128}` };
  if (!/^\d{1,3}$/.test(bits) || Number(bits) > (v4 ? 32 : 128)) return invalid();
  return { ok: true, value: `${ip}/${Number(bits)}` };
}
