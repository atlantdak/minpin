// The nonce of the REST API lives for 12 to 24 hours, and a screen may stay open longer. An
// expired one is replaced and the request sent again: the server refuses it before doing anything.
import { __ } from '@core/i18n';

const EXPIRED = 'rest_cookie_invalid_nonce';

export interface Session {
  fetch: typeof fetch;
  nonce: () => string;
}

export function createSession(firstNonce: string, userId: number, nonceUrl = '', request: typeof fetch = (...args) => fetch(...args)): Session {
  let nonce = firstNonce;
  let refreshing: Promise<boolean> | null = null;

  /** False: the person is signed out, or somebody else is signed in: the screen is not theirs. */
  async function refresh(): Promise<boolean> {
    const res = await request(nonceUrl, { credentials: 'same-origin' });
    const answer = res.ok ? await res.json().catch(() => null) as { user?: number; nonce?: string } | null : null;
    if (!answer?.nonce || answer.user !== userId) return false;
    nonce = answer.nonce;
    return true;
  }

  async function send(input: RequestInfo | URL, init: RequestInit = {}): Promise<Response> {
    try {
      return await request(input, { ...init, headers: { ...(init.headers as Record<string, string>), 'X-WP-Nonce': nonce } });
    } catch (error) {
      if ((error as Error | null)?.name === 'AbortError') throw error;
      // The browser says it in English and in its own words ("Failed to fetch"), and screens show it as it is.
      throw new TypeError(__('Could not reach the server. Please check your connection and try again.', 'minpin'));
    }
  }

  async function sessionFetch(input: RequestInfo | URL, init?: RequestInit): Promise<Response> {
    const res = await send(input, init);
    if (res.status !== 403 || !nonceUrl) return res;
    const code = await res.clone().json().then((body: { code?: string }) => body.code, () => null);
    if (code !== EXPIRED) return res;

    refreshing ??= refresh().finally(() => { refreshing = null; });
    if (await refreshing) return send(input, init);

    const message = __('You are signed out. Sign in in another tab, then try again here: nothing you typed is lost.', 'minpin');
    return new Response(JSON.stringify({ code: 'minpin_signed_out', message, data: { status: 401 } }), {
      status: 401,
      headers: { 'Content-Type': 'application/json' },
    });
  }

  return { fetch: sessionFetch, nonce: () => nonce };
}
