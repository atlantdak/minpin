// src/Frontend/AdminApp/web/bootstrap/readBootPayload.ts
import { onPageOrigin } from '@core/api/sameOrigin';
import { BootPayloadSchema, type BootPayload } from '@core/types/boot-payload';

export class BootTagMissingError extends Error {
  constructor() { super('MinPin admin boot tag not found: #minpin-admin-boot'); }
}

export class BootPayloadInvalidError extends Error {
  constructor(message: string, public readonly cause?: unknown) { super(message); }
}

/** Every address of the site the app requests or opens, on the origin of this page. */
function reachable(env: BootPayload['env']): BootPayload['env'] {
  const here = (address: string) => onPageOrigin(address, window.location);
  return {
    ...env,
    restRoot: here(env.restRoot),
    assetsUrl: here(env.assetsUrl),
    adminUrl: here(env.adminUrl),
    appBaseUrl: here(env.appBaseUrl),
    dashboardUrl: here(env.dashboardUrl),
    profileUrl: here(env.profileUrl),
    logoutUrl: here(env.logoutUrl),
    ...(env.nonceUrl === undefined ? {} : { nonceUrl: here(env.nonceUrl) }),
    ...(env.standaloneUrl ? { standaloneUrl: here(env.standaloneUrl) } : {}),
  };
}

export function readBootPayload(): BootPayload {
  const tag = document.getElementById('minpin-admin-boot');
  if (!tag) throw new BootTagMissingError();

  const text = tag.textContent ?? '';
  let raw: unknown;
  try {
    raw = JSON.parse(text);
  } catch (e) {
    throw new BootPayloadInvalidError('MinPin boot payload is not valid JSON', e);
  }

  const result = BootPayloadSchema.safeParse(raw);
  if (!result.success) {
    throw new BootPayloadInvalidError(
      'MinPin boot payload failed schema validation: ' + JSON.stringify(result.error.flatten())
    );
  }
  return { ...result.data, env: reachable(result.data.env) };
}
