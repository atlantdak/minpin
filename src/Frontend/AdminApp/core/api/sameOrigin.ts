// src/Frontend/AdminApp/core/api/sameOrigin.ts

const bareHost = (host: string): string => host.replace(/^www\./, '');

/**
 * The site's own address, moved to the origin the page was opened from.
 *
 * WordPress builds its addresses from the saved site address. When the page is opened with another
 * port, scheme or `www`, the browser takes them for another site and blocks every request. Only
 * an address on the same host is moved; any other one (a CDN, a separate home domain) stays as it is.
 */
export function onPageOrigin(address: string, page: Pick<Location, 'origin' | 'hostname'>): string {
  if (!/^https?:\/\//i.test(address)) return address;
  let url: URL;
  try {
    url = new URL(address);
  } catch {
    return address;
  }
  if (url.origin === page.origin || bareHost(url.hostname) !== bareHost(page.hostname)) return address;
  return page.origin + address.replace(/^https?:\/\/[^/?#]*/i, '');
}
