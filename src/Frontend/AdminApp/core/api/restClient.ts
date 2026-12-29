import { sendForm, type Sending } from '../../../shared/sendForm';
import { restUrl } from './restUrl';
// The client of the API, hard-bound to the /minpin/v1 namespace.
// Exposes getWithHeaders() for list endpoints with WP-style
// X-WP-Total / X-WP-TotalPages pagination headers.

/**
 * Extended ApiError preserving the WP REST error envelope fields:
 * - code:    minpin_* error code (or generic WP REST code)
 * - status:  HTTP status code
 * - data:    arbitrary data object from the envelope (e.g. {from, to, allowed})
 * - message: human-readable message
 */
export class ApiError extends Error {
  constructor(
    public readonly code: string,
    public readonly status: number,
    public readonly data: Record<string, unknown> | null,
    message: string,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

export interface RestClientConfig {
  restRoot: string;
  nonce: string;
  fetch?: typeof fetch;
  /** The nonce as it is now (session.ts), for an upload: it is not sent through `fetch`. */
  currentNonce?: () => string;
  /**
   * Ask for responses in the viewer's own language (`_locale=user`), so
   * server-built texts (setting labels, error messages) match the admin UI
   * language rather than the site language. Only the runtime turns it on.
   */
  userLocale?: boolean;
}

export interface PagedResponse<T> {
  data: T;
  totalItems: number;
  totalPages: number;
}

export interface PostWithMetaResult<T> {
  data: T;
  status: number;
}

export interface FileResult {
  blob: Blob;
  /** The name the server gave it; '' without one. */
  name: string;
}

export interface RestClient {
  get<T>(path: string, signal?: AbortSignal): Promise<T>;
  getWithHeaders<T>(path: string): Promise<PagedResponse<T>>;
  post<T>(path: string, body?: unknown, extraHeaders?: Record<string, string>): Promise<T>;
  postWithMeta<T>(path: string, body?: unknown, extraHeaders?: Record<string, string>): Promise<PostWithMetaResult<T>>;
  put<T>(path: string, body?: unknown): Promise<T>;
  delete<T>(path: string): Promise<T>;
  /** An answer that is a file, e.g. a PDF. */
  file(method: 'GET' | 'POST', path: string, body?: unknown): Promise<FileResult>;
  /** Sends files; `onProgress` gets the part that is sent, from 0 to 1. */
  upload(path: string, form: FormData, onProgress: (sent: number) => void): Sending;
}

/** A name outside of ASCII comes in filename*. */
function fileName(disposition: string): string {
  const encoded = /filename\*=UTF-8''([^;]+)/i.exec(disposition)?.[1];
  return encoded ? decodeURIComponent(encoded) : /filename="([^"]+)"/.exec(disposition)?.[1] ?? '';
}

export function createRestClient(config: RestClientConfig): RestClient {
  const f = config.fetch ?? fetch;

  const urlOf = (path: string) => restUrl(
    config.restRoot,
    config.userLocale ? path + (path.includes('?') ? '&' : '?') + '_locale=user' : path,
  );

  async function raw(
    method: string,
    path: string,
    body?: unknown,
    extraHeaders: Record<string, string> = {},
    signal?: AbortSignal,
  ): Promise<Response> {
    const res = await f(urlOf(path), {
      method,
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': config.nonce,
        ...extraHeaders,
      },
      body: body !== undefined ? JSON.stringify(body) : undefined,
      ...(signal ? { signal } : {}),
    });
    if (!res.ok) {
      let code = 'unknown_error';
      let data: Record<string, unknown> | null = null;
      let message = res.statusText;
      try {
        const envelope = await res.json() as {
          code?: string;
          message?: string;
          data?: Record<string, unknown>;
        };
        code    = envelope.code    ?? code;
        message = envelope.message ?? message;
        data    = envelope.data    ?? null;
      } catch {
        // JSON parse failed — leave defaults
      }
      throw new ApiError(code, res.status, data, message);
    }
    return res;
  }

  async function request<T>(
    method: string,
    path: string,
    body?: unknown,
    extraHeaders?: Record<string, string>,
    signal?: AbortSignal,
  ): Promise<T> {
    const res = await raw(method, path, body, extraHeaders, signal);
    return res.json() as Promise<T>;
  }

  return {
    get: <T>(path: string, signal?: AbortSignal) => request<T>('GET', path, undefined, undefined, signal),
    getWithHeaders: async <T>(path: string): Promise<PagedResponse<T>> => {
      const res = await raw('GET', path);
      const data = (await res.json()) as T;
      return {
        data,
        totalItems: Number(res.headers.get('X-WP-Total') ?? 0),
        totalPages: Number(res.headers.get('X-WP-TotalPages') ?? 1),
      };
    },
    post: <T>(path: string, body?: unknown, extraHeaders?: Record<string, string>) =>
      request<T>('POST', path, body, extraHeaders),
    postWithMeta: async <T>(
      path: string,
      body?: unknown,
      extraHeaders?: Record<string, string>
    ): Promise<PostWithMetaResult<T>> => {
      const res = await raw('POST', path, body, extraHeaders);
      const data = (await res.json()) as T;
      return { data, status: res.status };
    },
    put:    <T>(path: string, body?: unknown) => request<T>('PUT', path, body),
    delete: <T>(path: string) => request<T>('DELETE', path),
    file: async (method, path, body) => {
      const res = await raw(method, path, body);
      return { blob: await res.blob(), name: fileName(res.headers.get('Content-Disposition') ?? '') };
    },
    upload: (path, form, onProgress) => sendForm(urlOf(path), form, onProgress, { 'X-WP-Nonce': config.currentNonce?.() ?? config.nonce }),
  };
}
