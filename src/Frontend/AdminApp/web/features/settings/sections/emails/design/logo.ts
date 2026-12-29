// The logo of emails in the draft: a picture from the Media Library or the web
// address saved before (EmailRenderEnvironment::logoUrl()).
import type { EmailCatalog } from '@core/schemas/emails.schema';
import type { SettingsValues } from '@core/schemas/settings.schema';
import { knownPicture } from '@web/components/media/useMediaPicker';

export interface CurrentLogo {
  source: 'media' | 'url' | 'brand';
  /** '' when the picture is not known on this page. */
  url: string;
  name: string;
  /** "PNG · 720 × 192 px", as much of it as is known. */
  meta: string;
}

function fileName(url: string): string {
  const last = url.split(/[?#]/)[0].split('/').filter(Boolean).pop() ?? url;
  try {
    return decodeURIComponent(last);
  } catch {
    return last;
  }
}

/** The saved picture was deleted from the library: emails do without it. */
export function isLogoMissing(draft: SettingsValues, base: SettingsValues, catalog: EmailCatalog): boolean {
  const id = Number(draft.design_logo_id) || 0;
  return id > 0 && id === base.design_logo_id && catalog.logo.id !== id && !knownPicture(id);
}

/** null: no logo, emails show the name of the site. */
export function currentLogo(draft: SettingsValues, catalog: EmailCatalog): CurrentLogo | null {
  const id = Number(draft.design_logo_id) || 0;
  if (id > 0) {
    const picture = knownPicture(id);
    if (picture) {
      const kind = picture.mime.replace('image/', '').toUpperCase();
      const size = picture.width && picture.height ? ` · ${picture.width} × ${picture.height} px` : '';
      return { source: 'media', url: picture.url, name: picture.name || fileName(picture.url), meta: kind + size };
    }
    if (catalog.logo.source === 'media' && catalog.logo.id === id) {
      return { source: 'media', url: catalog.logo.url, name: fileName(catalog.logo.url), meta: '' };
    }
  }
  const url = String(draft.email_logo_url ?? '');
  if (url !== '') return { source: 'url', url, name: fileName(url), meta: '' };
  const brandLogo = catalog.brand_logo ?? '';
  return brandLogo === '' ? null : { source: 'brand', url: brandLogo, name: fileName(brandLogo), meta: '' };
}
